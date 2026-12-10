<?php

namespace App\Http\Controllers;

use App\Services\ReviewCatalog;
use App\Services\ReviewSubmission;
use App\Services\Turnstile;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

final class PublicReviewController
{
    public function create(Request $request, ReviewCatalog $catalog, Turnstile $turnstile): Response
    {
        $settings = $turnstile->clientSettings();
        $form = $settings === null ? null : $catalog->form();
        if ($form !== null) {
            $form['nonce'] = ReviewSubmission::nonce($request->session()->getId());
            $form['turnstile'] = $settings;
            $form['training_dates'] = $this->trainingDates();
        }

        return $this->page($request, Inertia::render('welcome', ['form' => $form]));
    }

    public function store(Request $request, ReviewCatalog $catalog, Turnstile $turnstile, ReviewSubmission $submission): RedirectResponse
    {
        abort_if(strlen($request->getContent()) > 262144, 413, 'Formulir terlalu besar.');
        $allowed = ['nonce', 'revision', 'trainer_id', 'training_id', 'trainer_revision', 'training_revision', 'training_date', 'answers', 'comment', 'turnstile_token'];
        $unexpected = array_diff(array_keys($request->all()), $allowed);
        $session = $request->session()->getId();
        $key = ReviewSubmission::key($session, $request->input('nonce'));

        try {
            if ($unexpected === [] && $key !== null && ReviewSubmission::exists($key)) {
                return $this->submitted($request);
            }
            $this->limit($session, (string) $request->ip());
            if ($unexpected !== []) {
                throw ValidationException::withMessages(['submission' => 'Formulir memuat data yang tidak dikenali.']);
            }
            if ($key === null) {
                throw ValidationException::withMessages(['nonce' => 'Sesi formulir berubah. Periksa kembali jawaban Anda, lalu coba lagi.']);
            }
            $data = $this->payload($request);
            $catalog->selection($data);

            if (! $turnstile->verifies($data['turnstile_token'])) {
                if (ReviewSubmission::exists($key)) {
                    return $this->submitted($request);
                }

                throw ValidationException::withMessages(['turnstile_token' => Turnstile::RETRY_MESSAGE]);
            }

            $submission->save($catalog, $data, $key, $turnstile->digest($data['turnstile_token']));
        } catch (QueryException $exception) {
            Log::error('Public review database operation failed.', ['sqlstate' => $exception->getCode()]);

            throw ValidationException::withMessages(['submission' => 'Evaluasi belum dapat disimpan. Silakan coba lagi.']);
        }

        return $this->submitted($request);
    }

    public function thanks(Request $request): Response
    {
        if ($request->session()->get('review_submitted') !== true) {
            return to_route('home');
        }

        return $this->page($request, Inertia::render('review/thank-you'));
    }

    private function submitted(Request $request): RedirectResponse
    {
        $request->session()->flash('review_submitted', true);

        return to_route('reviews.thanks');
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $revision = ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'];
        $dates = $this->trainingDates();
        // A form opened before the date field was added can still be submitted.
        $request->mergeIfMissing(['training_date' => $dates['max']]);

        return $request->validate([
            'revision' => $revision,
            'trainer_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'training_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'trainer_revision' => $revision,
            'training_revision' => $revision,
            'training_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$dates['min'], 'before_or_equal:'.$dates['max']],
            'answers' => ['bail', 'required', 'array', 'list'],
            'answers.*' => ['required', 'array:question_id,rating'],
            'answers.*.question_id' => ['bail', 'required', 'integer:strict', 'min:1', 'distinct:strict'],
            'answers.*.rating' => ['bail', 'required', 'integer:strict', 'between:1,5'],
            'comment' => ['bail', 'nullable', 'string', 'max:4000', 'not_regex:/\x00/'],
            'turnstile_token' => ['bail', 'required', 'string', 'max:2048'],
        ], [
            'revision.*' => ReviewCatalog::STALE_MESSAGE,
            'trainer_revision.*' => ReviewCatalog::STALE_MESSAGE,
            'training_revision.*' => ReviewCatalog::STALE_MESSAGE,
            'trainer_id.*' => 'Pilih trainer yang tersedia.',
            'training_id.*' => 'Pilih training yang tersedia.',
            'training_date.*' => 'Pilih tanggal training dalam 7 hari terakhir, termasuk hari ini (WIB).',
            'answers.*' => 'Beri satu nilai untuk setiap pertanyaan yang tampil.',
            'answers.*.question_id.*' => 'Beri satu nilai untuk setiap pertanyaan yang tampil.',
            'answers.*.rating.*' => 'Pilih nilai bintang 1 hingga 5.',
            'comment.string' => 'Komentar harus berupa teks.',
            'comment.max' => 'Komentar maksimal 4.000 karakter.',
            'comment.not_regex' => 'Komentar mengandung karakter yang tidak valid.',
            'turnstile_token.*' => Turnstile::RETRY_MESSAGE,
        ]);
    }

    /** @return array{min: string, max: string} */
    private function trainingDates(): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');

        return ['min' => $today->subDays(6)->toDateString(), 'max' => $today->toDateString()];
    }

    private function limit(string $session, string $ip): void
    {
        if (RateLimiter::hit('public-review:session:'.hash('sha256', $session)) > config()->integer('services.turnstile.session_limit')
            || RateLimiter::hit('public-review:ip:'.hash('sha256', $ip)) > config()->integer('services.turnstile.ip_limit')) {
            throw ValidationException::withMessages(['submission' => 'Terlalu banyak percobaan pengiriman. Tunggu sebentar, lalu coba lagi.']);
        }
    }

    private function page(Request $request, InertiaResponse $page): Response
    {
        $response = $page->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; frame-src https://challenges.cloudflare.com");

        return $response;
    }
}
