<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

/** @return array{int, int, list<array{int, int, string}>} */
function analyticsCatalog(): array
{
    $trainer = DB::table('trainers')->insertGetId(['name' => 'Nama trainer sekarang', 'is_active' => false]);
    $training = DB::table('trainings')->insertGetId(['name' => 'Nama training sekarang', 'is_active' => false]);
    $versions = [];
    foreach (['Materi awal', 'Penyampaian', 'Contoh', 'Diskusi', 'Materi revisi'] as $index => $text) {
        $question = $index === 4 ? $versions[0][0] : DB::table('questions')->insertGetId(['sort_order' => $index + 1]);
        $version = DB::table('question_versions')->insertGetId([
            'question_id' => $question, 'version_no' => $index === 4 ? 2 : 1, 'text' => $text, 'created_at' => now(),
        ]);
        $versions[] = [$question, $version, $text];
    }

    return [$trainer, $training, $versions];
}

function analyticsReview(int $trainer, int $training, string $date, array $versions, array $ratings, array $attributes = []): int
{
    $id = DB::table('reviews')->insertGetId([
        'trainer_id' => $trainer, 'training_id' => $training, 'submitted_at' => $date,
        'trainer_name_snapshot' => 'Nama trainer dulu', 'training_name_snapshot' => 'Nama training dulu',
        'submission_key' => hash('sha256', Str::random()), ...$attributes,
    ]);
    foreach ($ratings as $index => $rating) {
        [$question, $version, $text] = $versions[$index];
        DB::table('review_answers')->insert([
            'review_id' => $id, 'question_id' => $question, 'question_version_id' => $version,
            'question_text_snapshot' => $text, 'sort_order_snapshot' => $index + 1, 'rating' => $rating,
        ]);
    }

    return $id;
}

test('calculates review means, Jakarta buckets and answer counts including previously hidden reviews', function () {
    [$trainer, $training, $versions] = analyticsCatalog();
    $other = DB::table('trainers')->insertGetId(['name' => 'Trainer lain']);
    $otherTraining = DB::table('trainings')->insertGetId(['name' => 'Training lain']);
    analyticsReview($trainer, $training, '2026-12-09 17:00:00+00', $versions, [5, 4, 5, 3], ['comment' => 'Pertama']);
    analyticsReview($trainer, $training, '2026-12-12 16:59:59+00', [$versions[4], $versions[1]], [5, 5], ['comment' => '<b>Kedua</b>']);
    analyticsReview($trainer, $training, '2026-12-11 05:00:00+00', $versions, [1], ['is_hidden' => true, 'comment' => 'Komentar lama']);
    analyticsReview($trainer, $training, '2026-12-09 16:59:59+00', $versions, [1]);
    analyticsReview($trainer, $training, '2026-12-12 17:00:00+00', $versions, [1]);
    analyticsReview($other, $training, '2026-12-10 00:00:00+00', $versions, [1]);
    analyticsReview($trainer, $otherTraining, '2026-12-10 00:00:00+00', $versions, [1]);
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $query = "from=2026-12-10&to=2026-12-12&trainer_id=$trainer&training_id=$training";
    $mean = (4.25 + 5 + 1) / 3;
    $matchesMean = fn ($score) => abs($score - $mean) < 0.000001;
    $this->get("/admin/dashboard?$query")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/dashboard')
        ->where('summary.count', 3)->where('summary.score', $matchesMean)
        ->where('ranking.0.name', 'Nama trainer sekarang')->where('ranking.0.score', $matchesMean)
        ->has('trainingScores', 1)->where('trainingScores.0.id', $training)
        ->where('trainingScores.0.name', 'Nama training sekarang')
        ->where('trainingScores.0.count', 3)->where('trainingScores.0.score', $matchesMean)
        ->where('trainers.0.id', $trainer)
        ->where('trend.0.bucket', '2026-12-10')->where('trend.0.score', 4.25)
        ->where('trend.1.bucket', '2026-12-11')->where('trend.1.score', 1)->where('trend.1.count', 1)
        ->where('trend.2.bucket', '2026-12-12')->where('trend.2.score', 5)
        ->has('questions', 5)->where('questions.0.version', 1)->where('questions.1.version', 2)
        ->where('questions.2.score', 4.5)->where('questions.2.count', 2)
        ->where('distribution', [1, 0, 1, 1, 4])
        ->has('comments', 3)->where('comments.0.comment', '<b>Kedua</b>')->where('comments.1.comment', 'Komentar lama')
        ->where('comments.0.training_name_snapshot', 'Nama training dulu')->missing('comments.0.submission_key'));

    $this->get("/admin/dashboard?from=2026-12-10&to=2026-12-12&trainer_id=$trainer")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('trainingScores', 2)->where('trainingScores.0.id', $training)
        ->where('trainingScores.1.id', $otherTraining)->where('trainingScores.1.score', 1));

    $this->get("/admin/trainers/$trainer/evaluation?$query")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/trainers/evaluation')
        ->where('summary.score', $matchesMean)->where('breakdown.0.name', 'Nama training sekarang')
        ->where('breakdown.0.count', 3)->where('comments.total', 3));
});

test('ranks score ties by review count and stable ID and applies monthly buckets', function () {
    [$first, $training, $versions] = analyticsCatalog();
    $second = DB::table('trainers')->insertGetId(['name' => 'Trainer B']);
    $one = DB::table('trainers')->insertGetId(['name' => 'Trainer C']);
    $equalOne = DB::table('trainers')->insertGetId(['name' => 'Trainer D']);
    $empty = DB::table('trainers')->insertGetId(['name' => 'Trainer E']);
    analyticsReview($first, $training, '2026-01-01 01:00:00+00', $versions, [4]);
    analyticsReview($second, $training, '2026-01-01 01:00:00+00', $versions, [5]);
    analyticsReview($second, $training, '2026-03-01 01:00:00+00', $versions, [3]);
    analyticsReview($one, $training, '2026-03-01 01:00:00+00', $versions, [5]);
    analyticsReview($equalOne, $training, '2026-03-01 01:00:00+00', $versions, [4]);
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $this->get('/admin/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('summary.count', 5)->where('summary.score', 4.2)
        ->where('ranking.0.id', $one)->where('ranking.1.id', $second)
        ->where('ranking.2.id', $first)->where('ranking.3.id', $equalOne)
        ->has('ranking', 4)
        ->where('trend.0.bucket', '2026-01-01')->where('trend.1.bucket', '2026-02-01')
        ->where('trend.1.score', null)->where('trend.2.bucket', '2026-03-01'));
    $this->get("/admin/trainers/$empty/evaluation")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('summary.score', null)->where('summary.count', 0)->has('questions', 0)->has('comments.data', 0));
    $this->get('/admin/dashboard?from=2026-01-01&to=2026-01-31')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('grain', 'day')->has('trend', 31)->where('trend.30.bucket', '2026-01-31')->where('trend.30.score', null));
    $this->get('/admin/dashboard?from=2026-01-01&to=2026-02-01')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('grain', 'month')->has('trend', 2)->where('trend.1.bucket', '2026-02-01')->where('trend.1.score', null));
});

test('orders scores before rounding and paginates only comments for the requested trainer', function () {
    [$first, $training, $versions] = analyticsCatalog();
    $second = DB::table('trainers')->insertGetId(['name' => 'Trainer lain']);
    for ($i = 1; $i <= 16; $i++) {
        analyticsReview($first, $training, '2026-12-10 01:00:00+00', $versions, [4], ['comment' => "Komentar $i"]);
    }
    DB::statement('INSERT INTO questions (sort_order) SELECT generate_series(5, 254)');
    DB::statement("INSERT INTO question_versions (question_id, version_no, text, created_at)
        SELECT id, 1, 'Pertanyaan uji', CURRENT_TIMESTAMP FROM questions WHERE sort_order >= 5");
    $extra = DB::table('question_versions')->where('text', 'Pertanyaan uji')->orderBy('id')
        ->get(['question_id', 'id', 'text'])->map(fn ($version) => array_values((array) $version))->all();
    analyticsReview($second, $training, '2026-12-10 05:00:00+00', $extra, [5, ...array_fill(0, 249, 4)], ['comment' => 'Trainer lain']);
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $this->get('/admin/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('ranking.0.id', $second)->where('ranking.0.score', 4.004)
        ->where('ranking.1.id', $first)->where('ranking.1.score', 4));
    $this->get("/admin/trainers/$first/evaluation?training_id=$training&trainer_id=$second&page=2")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('trainer.id', $first)
            ->where('summary.count', 16)
            ->where('comments.total', 16)
            ->has('comments.data', 1)
            ->where('comments.data.0.comment', 'Komentar 1')
            ->where('comments.prev_page_url', fn ($url) => str_contains($url, "training_id=$training")));
});

test('authorizes analytics and shows filter errors without widening the population', function () {
    $this->get('/admin/dashboard')->assertRedirect('/login');
    $this->get('/admin/trainers/1/evaluation')->assertRedirect('/login');
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $this->get('/admin/trainers/99999999999999999999/evaluation')->assertNotFound();
    $this->get('/admin/dashboard?from=2026-12-31&to=2026-12-10&training_id=999999')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('filterErrors.to')->has('filterErrors.training_id')->where('summary.count', 0)->where('summary.score', null));
});
