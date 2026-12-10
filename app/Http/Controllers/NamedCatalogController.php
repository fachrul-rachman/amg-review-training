<?php

namespace App\Http\Controllers;

use App\Services\Catalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class NamedCatalogController
{
    public function index(string $catalog): Response
    {
        return Inertia::render('admin/catalog/index', [
            'catalog' => $catalog,
            'items' => $this->table($catalog)->orderBy('name')->orderBy('id')
                ->paginate(25, ['id', 'name as label', 'is_active']),
        ]);
    }

    public function create(string $catalog): Response
    {
        return Inertia::render('admin/catalog/form', ['catalog' => $catalog]);
    }

    public function edit(string $catalog, string $record): Response
    {
        $entry = $this->entry($catalog, Catalog::id($record));

        return Inertia::render('admin/catalog/form', [
            'catalog' => $catalog,
            'item' => ['id' => $entry->id, 'label' => $entry->name],
        ]);
    }

    public function store(Request $request, string $catalog): RedirectResponse
    {
        $name = $this->name($request);
        Catalog::write(function () use ($catalog, $name): void {
            $this->ensureUnique($catalog, $name);
            $this->table($catalog)->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        });

        return to_route('admin.catalog.index', ['catalog' => $catalog])->with('status', 'Data ditambahkan.');
    }

    public function update(Request $request, string $catalog, string $record): RedirectResponse
    {
        $id = Catalog::id($record);
        $name = $this->name($request);
        Catalog::write(function () use ($catalog, $id, $name): void {
            $this->entry($catalog, $id);
            $this->ensureUnique($catalog, $name, $id);
            $this->table($catalog)->where('id', $id)->update(['name' => $name, 'updated_at' => now()]);
        });

        $page = $request->integer('page', 1);

        return to_route('admin.catalog.index', ['catalog' => $catalog, ...($page > 1 ? ['page' => $page] : [])])
            ->with('status', 'Data diperbarui.');
    }

    public function status(Request $request, string $catalog, string $record): RedirectResponse
    {
        $id = Catalog::id($record);
        $request->validate(['is_active' => ['required', 'boolean']], [
            'is_active.required' => 'Pilih status.',
            'is_active.boolean' => 'Status tidak valid.',
        ]);
        $active = $request->boolean('is_active');

        Catalog::write(function () use ($catalog, $id, $active): void {
            $this->entry($catalog, $id);
            $this->table($catalog)->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
        });

        return to_route('admin.catalog.index', ['catalog' => $catalog, 'page' => $request->integer('page', 1)])
            ->with('status', $active ? 'Data diaktifkan.' : 'Data dinonaktifkan.');
    }

    private function name(Request $request): string
    {
        $data = $request->validate(['name' => ['bail', 'required', 'string', 'max:150', 'not_regex:/\x00/']], [
            'name.required' => 'Masukkan nama.',
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama maksimal 150 karakter.',
            'name.not_regex' => 'Nama mengandung karakter yang tidak valid.',
        ]);

        return $data['name'];
    }

    private function table(string $catalog): Builder
    {
        return match ($catalog) {
            'trainers' => DB::table('trainers'),
            'trainings' => DB::table('trainings'),
            default => abort(404),
        };
    }

    private function entry(string $catalog, int $id): stdClass
    {
        return $this->table($catalog)->where('id', $id)->firstOrFail();
    }

    private function ensureUnique(string $catalog, string $name, ?int $except = null): void
    {
        $matches = $this->table($catalog)->whereRaw('lower(name) = lower(?)', [$name]);
        if ($except !== null) {
            $matches->where('id', '<>', $except);
        }
        if ($matches->exists()) {
            throw ValidationException::withMessages(['name' => 'Nama sudah dipakai. Jika datanya nonaktif, aktifkan kembali dari daftar.']);
        }
    }
}
