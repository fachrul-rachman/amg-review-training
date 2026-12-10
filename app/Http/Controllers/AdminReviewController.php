<?php

namespace App\Http\Controllers;

use App\Services\ReviewFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class AdminReviewController
{
    private const COLUMNS = ['id', 'trainer_name_snapshot', 'training_name_snapshot', 'submitted_at', 'training_date'];

    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $filters = new ReviewFilters(['training_date' => $today, ...$request->query->all()], byTrainingDate: true);

        return Inertia::render('admin/reviews/index', [
            ...$filters->formProps(),
            'today' => $today,
            'reviews' => $filters->reviews()->orderByDesc('submitted_at')->orderByDesc('id')
                ->paginate(25, self::COLUMNS)->appends($filters->queryParameters())
                ->through(static function (stdClass $review): stdClass {
                    $review->submitted_at = CarbonImmutable::parse($review->submitted_at)->toIso8601String();

                    return $review;
                }),
        ]);
    }

    public function show(string $review): Response
    {
        $id = $this->reviewId($review);
        $entry = DB::table('reviews')->where('id', $id)->firstOrFail([...self::COLUMNS, 'comment']);
        $entry->submitted_at = CarbonImmutable::parse($entry->submitted_at)->toIso8601String();

        return Inertia::render('admin/reviews/show', [
            'review' => $entry,
            'answers' => DB::table('review_answers')->where('review_id', $id)->orderBy('sort_order_snapshot')
                ->get(['id', 'question_text_snapshot', 'rating']),
            'history' => DB::table('review_moderation_events as events')->join('users', 'users.id', '=', 'events.admin_id')
                ->where('events.review_id', $id)->orderByDesc('events.occurred_at')->orderByDesc('events.id')
                ->get(['events.id', 'events.action', 'events.reason', 'events.occurred_at', 'users.name as admin_name'])
                ->each(static function (stdClass $event): void {
                    $event->occurred_at = CarbonImmutable::parse($event->occurred_at)->toIso8601String();
                }),
        ]);
    }

    private function reviewId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
