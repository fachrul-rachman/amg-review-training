<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('requires admin authentication before reading or changing the catalogs', function () {
    foreach (['trainers', 'trainings', 'questions'] as $catalog) {
        $this->get("/admin/{$catalog}")->assertRedirect('/login');
        $this->post("/admin/{$catalog}")->assertRedirect('/login');
        $this->patch("/admin/{$catalog}/1/status")->assertRedirect('/login');
    }
    $this->patch('/admin/questions/1/order')->assertRedirect('/login');
});

test('manages names and reserves duplicates even if the original row is inactive', function (string $catalog) {
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => 0])->actingAs($admin);

    $this->get("/admin/{$catalog}/create")->assertOk();
    $this->from("/admin/{$catalog}/create")->post("/admin/{$catalog}", ['name' => '   '])
        ->assertSessionHasErrors('name');
    $this->from("/admin/{$catalog}/create")->post("/admin/{$catalog}", ['name' => "Katalog\x00uji"])
        ->assertSessionHasErrors('name');
    $this->post("/admin/{$catalog}", ['name' => '  Katalog Uji  ', 'is_active' => false])
        ->assertRedirect("/admin/{$catalog}");
    $record = DB::table($catalog)->sole();
    expect($record->name)->toBe('Katalog Uji')->and($record->is_active)->toBeTrue();
    $this->patch("/admin/{$catalog}/{$record->id}/status", ['is_active' => false])
        ->assertRedirect();

    $this->from("/admin/{$catalog}/create")->post("/admin/{$catalog}", ['name' => 'katalog UJI'])
        ->assertSessionHasErrors('name');
    expect(fn () => DB::transaction(fn () => DB::table($catalog)->insert(['name' => 'katalog uji'])))
        ->toThrow(QueryException::class);
    $this->get("/admin/{$catalog}/{$record->id}/edit")->assertOk();
    $this->patch("/admin/{$catalog}/{$record->id}", ['name' => 'Katalog Baru'])
        ->assertRedirect("/admin/{$catalog}");
    $this->patch("/admin/{$catalog}/{$record->id}/status", ['is_active' => true])
        ->assertRedirect();
    $this->get("/admin/{$catalog}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/catalog/index')
        ->where('items.data.0.id', $record->id)
        ->where('items.data.0.label', 'Katalog Baru')
        ->where('items.data.0.is_active', true));
    $this->delete("/admin/{$catalog}/{$record->id}")->assertMethodNotAllowed();
    $this->patch("/admin/{$catalog}/99999999999999999999", ['name' => 'Lainnya'])->assertNotFound();
})->with(['trainers', 'trainings']);

test('creates immutable question text versions and preserves them through status and ordering changes', function () {
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => 0])->actingAs($admin);

    $this->from('/admin/questions/create')->post('/admin/questions', ['text' => str_repeat('x', 501)])
        ->assertSessionHasErrors('text');
    $this->post('/admin/questions', ['text' => '  Bagaimana materi?  '])->assertRedirect('/admin/questions');
    $this->post('/admin/questions', ['text' => 'Bagaimana penyampaian?'])->assertRedirect('/admin/questions');
    [$first, $second] = DB::table('questions')->orderBy('sort_order')->get()->all();
    $this->patch("/admin/questions/{$first->id}", ['text' => 'Bagaimana materi?'])
        ->assertRedirect('/admin/questions');
    $this->assertDatabaseCount('question_versions', 2);

    $this->patch("/admin/questions/{$first->id}", ['text' => 'Apakah materi mudah dipahami?'])
        ->assertRedirect('/admin/questions');
    $this->patch("/admin/questions/{$first->id}/status", ['is_active' => false])->assertRedirect();
    $this->patch("/admin/questions/{$first->id}/order", ['direction' => 'down'])->assertRedirect();
    $this->patch("/admin/questions/{$first->id}/order", ['direction' => 'down'])->assertRedirect();

    $this->assertDatabaseCount('question_versions', 3);
    $this->assertDatabaseHas('question_versions', [
        'id' => $first->current_version_id, 'question_id' => $first->id, 'text' => 'Bagaimana materi?', 'version_no' => 1,
    ]);
    $this->assertDatabaseHas('question_versions', [
        'question_id' => $first->id, 'text' => 'Apakah materi mudah dipahami?', 'version_no' => 2,
    ]);
    $this->get('/admin/questions')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/catalog/index')
        ->where('items.data.0.id', $second->id)
        ->where('items.data.1.id', $first->id)
        ->missing('items.data.1.version_no')
        ->where('items.data.1.is_active', false));
    $this->patch("/admin/questions/{$first->id}/order", ['direction' => 'up'])->assertRedirect();
    $this->patch("/admin/questions/{$first->id}/status", ['is_active' => true])->assertRedirect();
    expect(DB::table('questions')->where('id', $first->id)->value('sort_order'))->toBe(1);
    $this->assertDatabaseCount('question_versions', 3);
    $this->delete("/admin/questions/{$first->id}")->assertMethodNotAllowed();

    expect(fn () => DB::transaction(fn () => DB::table('questions')->where('id', $second->id)
        ->update(['current_version_id' => $first->current_version_id])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('question_versions')->where('id', $first->current_version_id)
        ->update(['text' => 'Coba timpa'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('question_versions')->where('id', $first->current_version_id)
        ->delete()))->toThrow(QueryException::class);
});
