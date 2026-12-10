<?php

use App\Services\Catalog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.turnstile.site_key' => 'fixture-site-key',
        'services.turnstile.secret' => 'fixture-server-key',
        'services.turnstile.hostname' => 'reviews.example.test',
        'services.turnstile.action' => 'submit_review',
    ]);
    Http::preventStrayRequests();
});

function seedReviewCatalog(): void
{
    DB::table('trainers')->insert([
        ['name' => 'Trainer Uji', 'is_active' => true],
        ['name' => 'Trainer Nonaktif', 'is_active' => false],
    ]);
    DB::table('trainings')->insert(['name' => 'Training Uji']);

    foreach (['Kejelasan materi', 'Penyampaian trainer', 'Pertanyaan nonaktif'] as $offset => $text) {
        $id = DB::table('questions')->insertGetId(['sort_order' => $offset + 1, 'is_active' => $offset < 2]);
        $version = DB::table('question_versions')->insertGetId([
            'question_id' => $id, 'version_no' => 1, 'text' => $text, 'created_at' => now(),
        ]);
        DB::table('questions')->where('id', $id)->update(['current_version_id' => $version]);
    }
}

function reviewPayload(TestCase $test, string $token = 'fixture-token'): array
{
    $response = $test->get('/')->assertOk();
    $cookie = $response->getCookie(config('session.cookie'));
    $test->withCookie(config('session.cookie'), $cookie->getValue());
    $form = $response->viewData('page')['props']['form'];

    return [
        'nonce' => $form['nonce'],
        'revision' => $form['revision'],
        'trainer_id' => $form['trainers'][0]['id'],
        'trainer_revision' => $form['trainers'][0]['revision'],
        'training_id' => $form['trainings'][0]['id'],
        'training_revision' => $form['trainings'][0]['revision'],
        'training_date' => $form['training_dates']['max'],
        'answers' => array_map(fn (array $question) => ['question_id' => $question['id'], 'rating' => 4], $form['questions']),
        'comment' => '  Materi jelas.  ',
        'turnstile_token' => $token,
    ];
}

function reviewSiteverifyResult(array $extra = []): array
{
    return [...[
        'success' => true, 'hostname' => 'reviews.example.test', 'action' => 'submit_review',
    ], ...$extra];
}

test('offers only active catalog items and shows an unavailable form without a complete catalog', function () {
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('form', null));
    seedReviewCatalog();
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('form.trainers', 1)->has('form.trainings', 1)->has('form.questions', 2)
        ->where('form.questions.0.text', 'Kejelasan materi')
        ->missing('form.turnstile.secret'));
});

test('sets the training date window in WIB and stores the earliest allowed date separately from submission time', function () {
    $this->travelTo(Carbon::parse('2026-12-09 18:00:00', 'UTC'));
    seedReviewCatalog();
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult())]);
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('form.training_dates.min', '2026-12-04')
        ->where('form.training_dates.max', '2026-12-10'));
    $this->post('/reviews', [...reviewPayload($this), 'training_date' => '2026-12-04'])->assertRedirect('/thank-you');
    $review = DB::table('reviews')->sole();
    expect($review->training_date)->toBe('2026-12-04')
        ->and(Carbon::parse($review->submitted_at)->toIso8601String())->toBe('2026-12-09T18:00:00+00:00');
});

test('rejects invalid, cleared, future and more than six days old training dates before verification', function ($date) {
    $this->travelTo(Carbon::parse('2026-12-09 18:00:00', 'UTC'));
    seedReviewCatalog();
    $this->from('/')->post('/reviews', [...reviewPayload($this), 'training_date' => $date])
        ->assertSessionHasErrors('training_date');
    Http::assertNothingSent();
    $this->assertDatabaseEmpty('reviews');
})->with(['2026-12-03', '2026-12-11', '10/12/2026', null, [['2026-12-10']]]);

test('defaults to the current WIB training date for a form opened before the date field was added', function () {
    $this->travelTo(Carbon::parse('2026-12-09 18:00:00', 'UTC'));
    seedReviewCatalog();
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult())]);
    $payload = reviewPayload($this);
    unset($payload['training_date']);
    $this->post('/reviews', $payload)->assertRedirect('/thank-you');
    $this->assertDatabaseHas('reviews', ['training_date' => '2026-12-10']);
});

test('accepts one anonymous review with snapshots, server time, and a one-time thank you page', function () {
    seedReviewCatalog();
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult())]);
    $this->freezeTime(function (): void {
        $payload = reviewPayload($this);
        $this->get('/thank-you')->assertRedirect('/');
        $this->post('/reviews', $payload)->assertRedirect('/thank-you');
        $this->get('/thank-you')->assertInertia(fn (AssertableInertia $page) => $page->component('review/thank-you'));
        $this->get('/thank-you')->assertRedirect('/');
        $this->assertGuest();

        $review = DB::table('reviews')->sole();
        expect(Carbon::parse($review->submitted_at)->getTimestamp())->toBe(now()->getTimestamp())
            ->and($review->comment)->toBe('Materi jelas.');
        DB::table('trainers')->where('id', $payload['trainer_id'])->update(['name' => 'Trainer Baru']);
        $this->assertDatabaseHas('reviews', [
            'id' => $review->id, 'trainer_name_snapshot' => 'Trainer Uji', 'training_name_snapshot' => 'Training Uji',
        ]);
        $this->assertDatabaseHas('review_answers', [
            'review_id' => $review->id, 'question_id' => $payload['answers'][0]['question_id'],
            'question_text_snapshot' => 'Kejelasan materi', 'rating' => 4, 'sort_order_snapshot' => 1,
        ]);
        $this->assertDatabaseCount('review_answers', 2);
        expect(fn () => DB::transaction(fn () => DB::table('trainers')->where('id', $payload['trainer_id'])->delete()))
            ->toThrow(QueryException::class);
    });
});

test('rejects malformed or mismatched ratings and unexpected request fields atomically', function (Closure $change) {
    seedReviewCatalog();
    $payload = $change(reviewPayload($this));
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult())]);
    $this->from('/')->post('/reviews', $payload)->assertSessionHasErrors();
    $this->assertDatabaseEmpty('reviews');
    $this->assertDatabaseEmpty('review_answers');
})->with([
    'missing question' => fn (array $data) => [...$data, 'answers' => [$data['answers'][0]]],
    'duplicate question' => fn (array $data) => [...$data, 'answers' => [$data['answers'][0], $data['answers'][0]]],
    'inactive question' => fn (array $data) => [...$data, 'answers' => [$data['answers'][0], ['question_id' => $data['answers'][1]['question_id'] + 1, 'rating' => 4]]],
    'unknown question' => fn (array $data) => [...$data, 'answers' => [$data['answers'][0], ['question_id' => 999999, 'rating' => 4]]],
    'extra question' => fn (array $data) => [...$data, 'answers' => [...$data['answers'], ['question_id' => 999999, 'rating' => 4]]],
    'rating too low' => fn (array $data) => [...$data, 'answers' => [[...$data['answers'][0], 'rating' => 0], $data['answers'][1]]],
    'rating too high' => fn (array $data) => [...$data, 'answers' => [[...$data['answers'][0], 'rating' => 6], $data['answers'][1]]],
    'fractional rating' => fn (array $data) => [...$data, 'answers' => [[...$data['answers'][0], 'rating' => 4.5], $data['answers'][1]]],
    'client timestamps' => fn (array $data) => [...$data, 'submitted_at' => '2010-01-01'],
    'nested snapshots' => fn (array $data) => [...$data, 'answers' => [[...$data['answers'][0], 'question_text_snapshot' => 'Other'], $data['answers'][1]]],
]);

test('rejects stale catalog data including a change while Turnstile is verifying', function () {
    seedReviewCatalog();
    $payload = reviewPayload($this);
    Http::fake(['https://challenges.cloudflare.com/*' => function () use ($payload) {
        Catalog::write(fn () => DB::table('trainers')->where('id', $payload['trainer_id'])->update(['name' => 'Nama Baru']));

        return Http::response(reviewSiteverifyResult());
    }]);
    $this->from('/')->post('/reviews', $payload)->assertSessionHasErrors('catalog');
    $this->assertDatabaseEmpty('reviews');
});

test('rejects a changed question version before verification and accepts a compatible refreshed draft', function () {
    seedReviewCatalog();
    $payload = reviewPayload($this);
    $id = $payload['answers'][0]['question_id'];
    $version = DB::table('question_versions')->insertGetId([
        'question_id' => $id, 'version_no' => 2, 'text' => 'Teks versi baru', 'created_at' => now(),
    ]);
    DB::table('questions')->where('id', $id)->update(['current_version_id' => $version]);

    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult())]);
    $this->from('/')->post('/reviews', $payload)->assertSessionHasErrors('catalog');
    Http::assertNothingSent();
    $this->post('/reviews', [...reviewPayload($this), 'comment' => '   '])->assertRedirect('/thank-you');
    $this->assertDatabaseHas('reviews', ['comment' => null]);
    $this->assertDatabaseHas('review_answers', ['question_version_id' => $version, 'question_text_snapshot' => 'Teks versi baru']);
});

test('fails closed when Turnstile rejects or returns unexpected metadata', function (array $result) {
    seedReviewCatalog();
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult($result))]);
    $this->from('/')->post('/reviews', reviewPayload($this))->assertSessionHasErrors('turnstile_token')
        ->assertSessionMissing('_old_input.turnstile_token')->assertSessionMissing('_old_input.comment');
    $this->assertDatabaseEmpty('reviews');
})->with([
    'expired or replayed' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']]],
    'invalid' => [['success' => false, 'error-codes' => ['invalid-input-response']]],
    'wrong host' => [['hostname' => 'wrong.example.test']],
    'wrong action' => [['action' => 'login']],
]);

test('fails closed without a token or when the provider times out', function () {
    seedReviewCatalog();
    Http::fake(['https://challenges.cloudflare.com/*' => fn () => throw new ConnectionException('Test timeout')]);
    $payload = reviewPayload($this);
    $this->from('/')->post('/reviews', [...$payload, 'turnstile_token' => null])->assertSessionHasErrors('turnstile_token');
    Http::assertNothingSent();
    $this->from('/')->post('/reviews', $payload)->assertSessionHasErrors('turnstile_token');
    $this->assertDatabaseEmpty('reviews');
});

test('accepts a same-session retry of a committed nonce and rejects reuse of the token on a new nonce', function () {
    seedReviewCatalog();
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult())]);
    $payload = reviewPayload($this);
    $this->post('/reviews', $payload)->assertRedirect('/thank-you');
    $this->post('/reviews', ['nonce' => $payload['nonce']])->assertRedirect('/thank-you');
    Http::assertSentCount(1);

    $this->from('/')->post('/reviews', reviewPayload($this))->assertSessionHasErrors('turnstile_token');
    $this->withCookie(config('session.cookie'), Str::random(40));
    $this->from('/')->post('/reviews', $payload)->assertSessionHasErrors('nonce');
    $this->assertDatabaseCount('reviews', 1);
    $this->assertDatabaseCount('review_answers', 2);
});

test('enforces both review submission rate limits', function (string $limit) {
    seedReviewCatalog();
    config(["services.turnstile.{$limit}_limit" => 2]);
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(reviewSiteverifyResult(['success' => false]))]);
    foreach (range(1, 3) as $attempt) {
        if ($limit === 'ip') {
            $this->withCookie(config('session.cookie'), Str::random(40));
        }
        $payload = reviewPayload($this, "token-{$attempt}");
        $this->from('/')->post('/reviews', $payload)
            ->assertSessionHasErrors($attempt === 3 ? 'submission' : 'turnstile_token');
    }
    Http::assertSentCount(2);
    $this->assertDatabaseEmpty('reviews');
})->with(['session', 'ip']);

test('counts malformed or unsigned requests toward the public rate limit', function () {
    config(['services.turnstile.session_limit' => 2]);
    $page = $this->get('/')->assertOk();
    $this->withCookie(config('session.cookie'), $page->getCookie(config('session.cookie'))->getValue());

    $this->from('/')->post('/reviews', ['nonce' => 'invalid'])->assertSessionHasErrors('nonce');
    $this->from('/')->post('/reviews', [])->assertSessionHasErrors('nonce');
    $this->from('/')->post('/reviews', [])->assertSessionHasErrors('submission');
    Http::assertNothingSent();
    $this->assertDatabaseEmpty('reviews');
});

test('rejects submission when a selected catalog entry was deactivated', function (string $table, string $field) {
    seedReviewCatalog();
    $payload = reviewPayload($this);
    DB::table($table)->where('id', $payload[$field])->update(['is_active' => false]);

    $this->from('/')->post('/reviews', $payload)->assertSessionHasErrors('catalog');
    Http::assertNothingSent();
    $this->assertDatabaseEmpty('reviews');
})->with([['trainers', 'trainer_id'], ['trainings', 'training_id']]);

test('accepts visible dummy challenges in local testing and blocks the test keys in production', function (string $siteKey) {
    seedReviewCatalog();
    config([
        'services.turnstile.site_key' => $siteKey,
        'services.turnstile.secret' => '1x0000000000000000000000000000000AA',
        'services.turnstile.hostname' => 'example.com',
    ]);
    Http::fake(['https://challenges.cloudflare.com/*' => Http::response(['success' => true, 'hostname' => 'example.com'])]);
    $this->post('/reviews', reviewPayload($this, 'XXXX.DUMMY.TOKEN.XXXX'))->assertRedirect('/thank-you');
    $this->post('/reviews', reviewPayload($this, 'XXXX.DUMMY.TOKEN.XXXX'))->assertRedirect('/thank-you');
    $this->assertDatabaseCount('reviews', 2);

    app()->detectEnvironment(fn () => 'production');
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('form', null));
})->with(['1x00000000000000000000AA', '3x00000000000000000000FF']);
