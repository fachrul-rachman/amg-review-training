<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;

final class ReviewAnalytics
{
    private const AVERAGE_RATING = 'avg(rating::numeric)';

    private const NONBLANK_COMMENT = "comment ~ '[^[:space:]]'";

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function snapshot(Closure $read): mixed
    {
        return DB::transaction(static function () use ($read): mixed {
            // Keep separate reads on the same snapshot while new reviews arrive.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }

            return $read();
        });
    }

    /** @return array<string, mixed> */
    public function report(ReviewFilters $filters, bool $trainerDetail = false): array
    {
        $population = $filters->reviews()->select('id', 'trainer_id', 'training_id', 'submitted_at');
        $populationSql = $population->toSql();
        $averageRating = self::AVERAGE_RATING;
        $from = $filters->localDate('from')?->toDateString();
        $to = $filters->localDate('to')?->toDateString();
        $row = DB::selectOne(<<<SQL
            WITH population AS ($populationSql),
            answers AS (
                SELECT a.review_id, a.question_version_id, a.rating
                FROM review_answers a JOIN population p ON p.id = a.review_id
            ),
            scores AS (
                SELECT p.id, p.trainer_id, p.training_id, (p.submitted_at AT TIME ZONE 'Asia/Jakarta')::date AS local_date,
                    $averageRating AS score
                FROM population p JOIN answers a ON a.review_id = p.id
                GROUP BY p.id, p.trainer_id, p.training_id, p.submitted_at
            ),
            dates AS (
                SELECT coalesce(?::date, min(local_date)) AS first_day,
                    coalesce(?::date, max(local_date)) AS last_day,
                    count(*) AS count, avg(score) AS score
                FROM scores
            ),
            grain AS (
                SELECT *, CASE WHEN ? AND last_day - first_day < 31 THEN 'day' ELSE 'month' END AS unit
                FROM dates
            ),
            trend_scores AS (
                SELECT date_trunc(g.unit, s.local_date::timestamp)::date AS bucket, count(*) AS count, avg(s.score) AS score
                FROM scores s CROSS JOIN grain g
                GROUP BY 1
            ),
            trend AS (
                SELECT period.start::date AS bucket, coalesce(t.count, 0) AS count, t.score
                FROM grain g
                CROSS JOIN LATERAL generate_series(
                    date_trunc(g.unit, g.first_day::timestamp),
                    date_trunc(g.unit, g.last_day::timestamp),
                    ('1 ' || g.unit)::interval
                ) AS period(start)
                LEFT JOIN trend_scores t ON t.bucket = period.start::date
                WHERE g.count > 0
            ),
            trainer_scores AS (
                SELECT c.id, c.name, count(*) AS count, avg(s.score) AS score
                FROM scores s JOIN trainers c ON c.id = s.trainer_id
                GROUP BY c.id, c.name
            ),
            training_scores AS (
                SELECT c.id, c.name, count(*) AS count, avg(s.score) AS score
                FROM scores s JOIN trainings c ON c.id = s.training_id
                GROUP BY c.id, c.name
            ),
            question_scores AS (
                SELECT v.id, v.question_id, v.version_no AS version, v.text AS name, count(*) AS count, avg(a.rating::numeric) AS score
                FROM answers a JOIN question_versions v ON v.id = a.question_version_id
                GROUP BY v.id
            ),
            distribution AS (
                SELECT a.rating, count(*) AS count FROM answers a GROUP BY a.rating
            )
            SELECT jsonb_build_object(
                'summary', jsonb_build_object('count', g.count, 'score', g.score),
                'grain', g.unit,
                'trend', coalesce((SELECT jsonb_agg(t ORDER BY t.bucket) FROM trend t), '[]'),
                'trainers', coalesce((SELECT jsonb_agg(s ORDER BY s.score DESC, s.count DESC, s.id) FROM trainer_scores s), '[]'),
                'trainingScores', coalesce((SELECT jsonb_agg(s ORDER BY s.score DESC, s.count DESC, s.id) FROM training_scores s), '[]'),
                'questions', coalesce((SELECT jsonb_agg(q ORDER BY q.question_id, q.version) FROM question_scores q), '[]'),
                'distribution', (
                    SELECT jsonb_agg(coalesce(d.count, 0) ORDER BY stars.rating)
                    FROM generate_series(1, 5) stars(rating) LEFT JOIN distribution d USING (rating)
                )
            ) AS report FROM grain g
            SQL, [...$population->getBindings(), $from, $to, ($from !== null || $to !== null) ? 1 : 0]);

        if (! is_string($row->report ?? null)) {
            throw new JsonException('Analytics query did not return a report.');
        }

        $report = json_decode($row->report, true, flags: JSON_THROW_ON_ERROR);
        $report['groups'] = $report[$trainerDetail ? 'trainingScores' : 'trainers'];
        unset($report['trainers']);
        if ($trainerDetail) {
            unset($report['trainingScores']);
        }

        return $report;
    }

    public function comments(ReviewFilters $filters): Builder
    {
        return $filters->reviews()
            ->whereRaw(self::NONBLANK_COMMENT)
            ->orderByDesc('submitted_at')->orderByDesc('id')
            ->select('id', 'submitted_at', 'trainer_name_snapshot', 'training_name_snapshot', 'comment');
    }

    public function scoredReviews(ReviewFilters $filters): Builder
    {
        $score = DB::table('review_answers')->selectRaw(self::AVERAGE_RATING)
            ->whereColumn('review_answers.review_id', 'reviews.id');

        return $filters->reviews()
            ->select('id', 'submitted_at', 'trainer_name_snapshot', 'training_name_snapshot')
            ->selectRaw('CASE WHEN '.self::NONBLANK_COMMENT.' THEN comment END AS comment')
            ->selectSub($score, 'score');
    }

    public function commentForDisplay(stdClass $review): stdClass
    {
        $review->submitted_at = CarbonImmutable::parse($review->submitted_at)->toIso8601String();

        return $review;
    }
}
