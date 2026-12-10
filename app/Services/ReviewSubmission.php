<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReviewSubmission
{
    public static function nonce(string $sessionId): string
    {
        $value = bin2hex(random_bytes(32));

        return $value.'.'.self::signature($sessionId, $value);
    }

    public static function key(string $sessionId, mixed $nonce): ?string
    {
        if (is_string($nonce) && preg_match('/^[a-f0-9]{64}\.[a-f0-9]{64}$/D', $nonce)) {
            [$value, $signature] = explode('.', $nonce, 2);
            if (hash_equals(self::signature($sessionId, $value), $signature)) {
                return hash('sha256', $value);
            }
        }

        return null;
    }

    /** @phpstan-impure */
    public static function exists(string $key): bool
    {
        return DB::table('reviews')->where('submission_key', $key)->exists();
    }

    /** @param array<string, mixed> $data */
    public function save(ReviewCatalog $catalog, array $data, string $key, ?string $turnstileDigest): void
    {
        Catalog::write(function () use ($catalog, $data, $key, $turnstileDigest): void {
            if (self::exists($key)) {
                return;
            }
            if ($turnstileDigest !== null && DB::table('reviews')->where('turnstile_digest', $turnstileDigest)->exists()) {
                throw ValidationException::withMessages(['turnstile_token' => Turnstile::RETRY_MESSAGE]);
            }

            $selection = $catalog->selection($data);
            $id = DB::table('reviews')->insertGetId([
                'trainer_id' => $selection['trainer']['id'],
                'training_id' => $selection['training']['id'],
                'trainer_name_snapshot' => $selection['trainer']['name'],
                'training_name_snapshot' => $selection['training']['name'],
                'training_date' => $data['training_date'],
                'comment' => $data['comment'] ?? null,
                'submitted_at' => now(),
                'submission_key' => $key,
                'turnstile_digest' => $turnstileDigest,
            ]);

            $byQuestion = array_column($data['answers'], 'rating', 'question_id');
            $answers = [];
            foreach ($selection['questions'] as $index => $question) {
                $answers[] = [
                    'review_id' => $id,
                    'question_id' => $question['id'],
                    'question_version_id' => $question['version_id'],
                    'question_text_snapshot' => $question['text'],
                    'sort_order_snapshot' => $index + 1,
                    'rating' => $byQuestion[$question['id']],
                ];
            }
            foreach (array_chunk($answers, 500) as $batch) {
                DB::table('review_answers')->insert($batch);
            }
        });
    }

    private static function signature(string $sessionId, string $value): string
    {
        return hash_hmac('sha256', $sessionId.':'.$value, config()->string('app.key'));
    }
}
