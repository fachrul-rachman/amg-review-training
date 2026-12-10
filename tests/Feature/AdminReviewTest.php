<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function listedReview(string $submittedAt = '2026-12-10 12:00:00+00', array $overrides = []): int
{
    $trainer = DB::table('trainers')->insertGetId(['name' => Str::random(), 'is_active' => false]);
    $training = DB::table('trainings')->insertGetId(['name' => Str::random(), 'is_active' => false]);

    return DB::table('reviews')->insertGetId([
        'trainer_id' => $trainer,
        'training_id' => $training,
        'trainer_name_snapshot' => 'Trainer lama',
        'training_name_snapshot' => 'Training lama',
        'training_date' => '2026-12-10',
        'comment' => '<script>Uji komentar</script>',
        'submitted_at' => $submittedAt,
        'submission_key' => hash('sha256', Str::random()),
        ...$overrides,
    ]);
}

test('protects review reads from guests and inactive admins', function () {
    $this->get('/admin/reviews')->assertRedirect('/login');
    $this->get('/admin/reviews/1')->assertRedirect('/login');

    $admin = User::factory()->create(['is_active' => false])->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $this->get('/admin/reviews')->assertRedirect('/login');
    $this->get('/admin/reviews/1')->assertRedirect('/login');
});

test('defaults to today in Jakarta and filters by training date and either catalog with stable pagination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 18:00:00+00'));
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $late = listedReview('2026-12-11 05:00:00+00');
    $selection = DB::table('reviews')->where('id', $late)->first();
    $ids = ['trainer_id' => $selection->trainer_id, 'training_id' => $selection->training_id];
    $sameDay = listedReview('2026-12-10 16:59:59+00', $ids);
    $legacy = listedReview('2026-12-10 16:59:59+00', [...$ids, 'is_hidden' => true]);
    $previous = listedReview('2026-12-10 08:00:00+00', [...$ids, 'training_date' => '2026-12-09']);
    $undated = listedReview('2026-12-10 17:00:00+00', [...$ids, 'training_date' => null]);
    listedReview('2026-12-10 14:00:00+00', ['trainer_id' => $selection->trainer_id]);
    listedReview('2026-12-10 14:00:00+00', ['training_id' => $selection->training_id]);
    $fixture = DB::table('reviews')->where('id', $sameDay)->first();
    for ($i = 0; $i < 24; $i++) {
        DB::table('reviews')->insert([...(array) $fixture, 'id' => 100 + $i, 'submission_key' => hash('sha256', "review-$i")]);
    }

    $this->get('/admin/reviews')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/reviews/index')->where('today', '2026-12-10')
        ->where('filters.training_date', '2026-12-10')->where('reviews.total', 29)
        ->where('reviews.data.0.id', $late)->where('reviews.data.0.training_date', '2026-12-10'));
    $this->get("/admin/reviews?trainer_id={$ids['trainer_id']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('reviews.total', 28));
    $this->get("/admin/reviews?training_id={$ids['training_id']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('reviews.total', 28));

    $query = http_build_query([...$ids, 'training_date' => '2026-12-10']);
    $this->get("/admin/reviews?$query")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('reviews.data', 25)->where('reviews.total', 27)
        ->where('reviews.data.0.id', $late)->where('reviews.data.1.id', 123)
        ->where('reviews.next_page_url', fn ($url) => str_contains($url, 'training_date=2026-12-10') && str_ends_with($url, 'page=2')));
    $this->get("/admin/reviews?$query&page=2")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('reviews.data', 2)->where('reviews.data.0.id', $legacy)->where('reviews.data.1.id', $sameDay)
        ->missing('reviews.data.0.is_hidden'));
    $this->get('/admin/reviews?training_date=2026-12-09')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reviews.total', 1)->where('reviews.data.0.id', $previous));
    $this->get('/admin/reviews?training_date=unknown')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reviews.total', 1)->where('reviews.data.0.id', $undated));
    $this->get('/admin/reviews?training_date=all')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reviews.total', 31));
    $this->get('/admin/reviews?training_date=2026-02-30&trainer_id=99999999999999999999')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('filterErrors.training_date')->has('filterErrors.trainer_id')->where('reviews.total', 0));
});

test('preserves immutable snapshots and legacy history after removing moderation actions', function () {
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $review = listedReview(overrides: ['is_hidden' => true]);
    $question = DB::table('questions')->insertGetId(['sort_order' => 1]);
    $version = DB::table('question_versions')->insertGetId(['question_id' => $question, 'version_no' => 1, 'text' => 'Versi lama', 'created_at' => now()]);
    DB::table('review_answers')->insert([
        'review_id' => $review, 'question_id' => $question, 'question_version_id' => $version,
        'question_text_snapshot' => 'Pertanyaan asli', 'sort_order_snapshot' => 1, 'rating' => 4,
    ]);
    DB::table('review_moderation_events')->insert([
        'review_id' => $review, 'admin_id' => $admin->id, 'action' => 'hide', 'reason' => 'Alasan lama', 'occurred_at' => now(),
    ]);

    $path = "/admin/reviews/$review";
    $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/reviews/show')->where('review.comment', '<script>Uji komentar</script>')
        ->where('review.trainer_name_snapshot', 'Trainer lama')->where('review.training_date', '2026-12-10')
        ->missing('review.is_hidden')->missing('review.submission_key')->missing('review.turnstile_digest')
        ->where('answers.0.question_text_snapshot', 'Pertanyaan asli')->where('answers.0.rating', 4)
        ->has('history', 1)->where('history.0.action', 'hide')->where('history.0.reason', 'Alasan lama')
        ->where('history.0.admin_name', $admin->name));
    $this->patch("$path/hide")->assertNotFound();
    $this->patch("$path/restore")->assertNotFound();
    $this->patch($path, ['comment' => 'Mutasi'])->assertMethodNotAllowed();
    $this->delete($path)->assertMethodNotAllowed();
    $this->get('/admin/reviews/99999999999999999999')->assertNotFound();
    expect(fn () => DB::transaction(fn () => DB::table('review_moderation_events')->where('review_id', $review)->delete()))
        ->toThrow(QueryException::class);
});
