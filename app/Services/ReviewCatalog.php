<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * @phpstan-type ReviewQuestion array{id: int, version_id: int, text: string}
 * @phpstan-type ReviewOption array{id: int, name: string, revision: string}
 */
final class ReviewCatalog
{
    public const STALE_MESSAGE = 'Formulir diperbarui karena katalog berubah. Periksa lagi pilihan dan jawaban Anda.';

    /** @return array{trainers: list<ReviewOption>, trainings: list<ReviewOption>, questions: list<ReviewQuestion>, revision: string}|null */
    public function form(): ?array
    {
        $trainers = $this->options('trainers');
        $trainings = $this->options('trainings');
        $questions = $this->questions();

        if ($trainers === [] || $trainings === [] || $questions === []) {
            return null;
        }

        return [
            'trainers' => $trainers,
            'trainings' => $trainings,
            'questions' => $questions,
            'revision' => $this->revision($questions),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{trainer: ReviewOption, training: ReviewOption, questions: list<ReviewQuestion>}
     */
    public function selection(array $data): array
    {
        $trainer = $this->activeOptions('trainers')->where('id', $data['trainer_id'])->first();
        $training = $this->activeOptions('trainings')->where('id', $data['training_id'])->first();
        $questions = $this->questions();
        if ($trainer === null || $training === null || $questions === []) {
            throw ValidationException::withMessages(['catalog' => self::STALE_MESSAGE]);
        }

        $trainerOption = $this->option($trainer);
        $trainingOption = $this->option($training);
        if ($trainerOption['revision'] !== $data['trainer_revision']
            || $trainingOption['revision'] !== $data['training_revision']
            || $this->revision($questions) !== $data['revision']) {
            throw ValidationException::withMessages(['catalog' => self::STALE_MESSAGE]);
        }

        $actual = array_column($data['answers'], 'question_id');
        $expected = array_column($questions, 'id');
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw ValidationException::withMessages(['answers' => 'Beri satu nilai untuk setiap pertanyaan yang tampil.']);
        }

        return ['trainer' => $trainerOption, 'training' => $trainingOption, 'questions' => $questions];
    }

    private function activeOptions(string $table): Builder
    {
        return DB::table($table)->where('is_active', true);
    }

    /** @return list<ReviewOption> */
    private function options(string $table): array
    {
        $rows = $this->activeOptions($table)->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return array_values($rows->map(fn (stdClass $row): array => $this->option($row))->all());
    }

    /** @return ReviewOption */
    private function option(stdClass $row): array
    {
        return [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'revision' => hash('sha256', json_encode([$row->id, $row->name], JSON_THROW_ON_ERROR)),
        ];
    }

    /** @return list<ReviewQuestion> */
    private function questions(): array
    {
        $rows = DB::table('questions')->join('question_versions', 'questions.current_version_id', '=', 'question_versions.id')
            ->where('questions.is_active', true)->orderBy('questions.sort_order')
            ->get(['questions.id', 'question_versions.id as version_id', 'question_versions.text']);

        return array_values($rows->map(fn (stdClass $row): array => [
            'id' => (int) $row->id, 'version_id' => (int) $row->version_id, 'text' => (string) $row->text,
        ])->all());
    }

    /** @param list<ReviewQuestion> $questions */
    private function revision(array $questions): string
    {
        return hash('sha256', implode(',', array_column($questions, 'version_id')));
    }
}
