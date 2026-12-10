<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use stdClass;

final class ReviewFilters
{
    /** @var array<string, mixed> */
    private array $input;

    /** @var array<string, list<string>> */
    private array $errors;

    /** @var array<string, mixed> */
    private array $valid;

    /** @param array<string, mixed> $input */
    public function __construct(array $input, bool $byTrainingDate = false)
    {
        $date = ['date_format:Y-m-d', 'not_regex:/^0000-/'];
        $rules = [
            'trainer_id' => ['bail', 'nullable', 'integer', 'exists:trainers,id'],
            'training_id' => ['bail', 'nullable', 'integer', 'exists:trainings,id'],
        ];
        if ($byTrainingDate) {
            $rules['training_date'] = in_array($input['training_date'] ?? null, ['all', 'unknown'], true)
                ? ['required', Rule::in(['all', 'unknown'])]
                : ['bail', 'required', ...$date];
        } else {
            $rules['from'] = ['bail', 'nullable', ...$date];
            $rules['to'] = ['bail', 'nullable', ...$date, Rule::when(is_string($input['from'] ?? null), 'after_or_equal:from')];
        }
        $this->input = array_intersect_key($input, $rules);
        $validator = Validator::make($this->input, $rules, [
            'from.*' => 'Tanggal awal tidak valid.',
            'to.*' => 'Tanggal akhir tidak valid.',
            'to.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            'trainer_id.*' => 'Pilihan trainer tidak valid.',
            'training_id.*' => 'Pilihan training tidak valid.',
            'training_date.*' => 'Tanggal training tidak valid.',
        ]);
        $this->errors = array_map(array_values(...), $validator->errors()->getMessages());
        $this->valid = $this->errors === [] ? array_filter($validator->validated(), static fn (mixed $value): bool => $value !== null) : [];
    }

    /** @return array<string, mixed> */
    public function queryParameters(): array
    {
        return $this->valid;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    public function localDate(string $field): ?CarbonImmutable
    {
        return isset($this->valid[$field]) ? CarbonImmutable::parse($this->valid[$field], 'Asia/Jakarta') : null;
    }

    public function reviews(): Builder
    {
        $reviews = DB::table('reviews');
        if ($this->errors !== []) {
            return $reviews->whereRaw('false');
        }

        foreach (['trainer_id', 'training_id'] as $field) {
            if (isset($this->valid[$field])) {
                $reviews->where($field, $this->valid[$field]);
            }
        }
        $trainingDate = $this->valid['training_date'] ?? 'all';
        if ($trainingDate === 'unknown') {
            $reviews->whereNull('training_date');
        } elseif ($trainingDate !== 'all') {
            $reviews->where('training_date', $trainingDate);
        }
        if ($start = $this->localDate('from')) {
            $reviews->where('submitted_at', '>=', $start->toIso8601String());
        }
        if ($end = $this->localDate('to')) {
            $reviews->where('submitted_at', '<', $end->addDay()->toIso8601String());
        }

        return $reviews;
    }

    /** @return array{filters: stdClass, filterErrors: stdClass, trainers: mixed, trainings: mixed} */
    public function formProps(): array
    {
        return [
            'filters' => (object) array_filter($this->input, 'is_scalar'),
            'filterErrors' => (object) $this->errors,
            'trainers' => DB::table('trainers')->orderBy('name')->get(['id', 'name']),
            'trainings' => DB::table('trainings')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
