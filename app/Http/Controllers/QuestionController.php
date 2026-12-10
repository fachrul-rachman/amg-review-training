<?php

namespace App\Http\Controllers;

use App\Services\Catalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class QuestionController
{
    public function index(): Response
    {
        return Inertia::render('admin/catalog/index', [
            'catalog' => 'questions',
            'items' => $this->versions()->orderBy('questions.sort_order')->paginate(25, [
                'questions.id', 'questions.is_active', 'question_versions.text as label',
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/catalog/form', ['catalog' => 'questions']);
    }

    public function edit(string $question): Response
    {
        $entry = $this->versions()->where('questions.id', Catalog::id($question))
            ->firstOrFail(['questions.id', 'question_versions.text as label']);

        return Inertia::render('admin/catalog/form', ['catalog' => 'questions', 'item' => $entry]);
    }

    public function store(Request $request): RedirectResponse
    {
        $text = $this->text($request);
        Catalog::write(function () use ($text): void {
            $position = (int) DB::table('questions')->max('sort_order') + 1;
            $id = DB::table('questions')->insertGetId(['sort_order' => $position, 'created_at' => now(), 'updated_at' => now()]);
            $this->addVersion($id, 1, $text);
        });

        return to_route('admin.questions.index')->with('status', 'Pertanyaan ditambahkan.');
    }

    public function update(Request $request, string $question): RedirectResponse
    {
        $id = Catalog::id($question);
        $text = $this->text($request);
        Catalog::write(function () use ($id, $text): void {
            $current = $this->versions()->where('questions.id', $id)
                ->firstOrFail(['question_versions.text', 'question_versions.version_no']);
            if ($current->text !== $text) {
                $this->addVersion($id, $current->version_no + 1, $text);
            }
        });

        return $this->backToList($request, 'Pertanyaan disimpan.');
    }

    public function status(Request $request, string $question): RedirectResponse
    {
        $id = Catalog::id($question);
        $request->validate(['is_active' => ['required', 'boolean']], [
            'is_active.required' => 'Pilih status.',
            'is_active.boolean' => 'Status tidak valid.',
        ]);
        $active = $request->boolean('is_active');
        Catalog::write(function () use ($id, $active): void {
            $changed = DB::table('questions')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
            abort_if($changed === 0, 404);
        });

        return $this->backToList($request, $active ? 'Pertanyaan diaktifkan.' : 'Pertanyaan dinonaktifkan.');
    }

    public function order(Request $request, string $question): RedirectResponse
    {
        $id = Catalog::id($question);
        $data = $request->validate(['direction' => ['required', 'in:up,down']], [
            'direction.required' => 'Pilih arah perpindahan.',
            'direction.in' => 'Arah perpindahan tidak valid.',
        ]);
        $up = $data['direction'] === 'up';
        Catalog::write(function () use ($id, $up): void {
            $current = DB::table('questions')->where('id', $id)->firstOrFail(['sort_order']);
            $neighbor = DB::table('questions')->where('sort_order', $up ? '<' : '>', $current->sort_order)
                ->orderBy('sort_order', $up ? 'desc' : 'asc')->first(['id', 'sort_order']);
            if ($neighbor !== null) {
                DB::update('UPDATE questions SET sort_order = CASE WHEN id = ? THEN CAST(? AS integer) ELSE CAST(? AS integer) END, updated_at = ? WHERE id IN (?, ?)', [
                    $id, $neighbor->sort_order, $current->sort_order, now(), $id, $neighbor->id,
                ]);
            }
        });

        return $this->backToList($request, 'Urutan pertanyaan disimpan.');
    }

    private function text(Request $request): string
    {
        $data = $request->validate(['text' => ['bail', 'required', 'string', 'max:500', 'not_regex:/\x00/']], [
            'text.required' => 'Masukkan teks pertanyaan.',
            'text.string' => 'Pertanyaan harus berupa teks.',
            'text.max' => 'Pertanyaan maksimal 500 karakter.',
            'text.not_regex' => 'Pertanyaan mengandung karakter yang tidak valid.',
        ]);

        return $data['text'];
    }

    private function versions(): Builder
    {
        return DB::table('questions')->join('question_versions', 'questions.current_version_id', '=', 'question_versions.id');
    }

    private function addVersion(int $question, int $number, string $text): void
    {
        $id = DB::table('question_versions')->insertGetId([
            'question_id' => $question, 'version_no' => $number, 'text' => $text, 'created_at' => now(),
        ]);
        DB::table('questions')->where('id', $question)->update(['current_version_id' => $id, 'updated_at' => now()]);
    }

    private function backToList(Request $request, string $message): RedirectResponse
    {
        $page = $request->integer('page', 1);

        return to_route('admin.questions.index', $page > 1 ? ['page' => $page] : [])->with('status', $message);
    }
}
