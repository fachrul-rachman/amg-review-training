<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('protects pages and account mutations and has no public registration', function () {
    $this->get('/admin/dashboard')->assertRedirect('/login');
    $this->get('/admin/accounts')->assertRedirect('/login');
    $this->post('/admin/accounts')->assertRedirect('/login');
    $this->patch('/admin/accounts/1/status')->assertRedirect('/login');
    $this->patch('/admin/accounts/1')->assertRedirect('/login');
    $this->get('/register')->assertNotFound();
    $this->get('/logout')->assertMethodNotAllowed();
});

test('normalizes a phone at login, rotates the session, and invalidates it on logout', function () {
    $admin = User::factory()->create(['phone' => '+628123456789', 'password' => 'contoh sandi uji']);
    $this->withSession(['_token' => 'previous-token']);
    $oldSession = session()->getId();

    $this->post('/login', ['phone' => '0812 3456-789', 'password' => 'contoh sandi uji'])
        ->assertRedirect('/admin/dashboard');
    $this->assertAuthenticatedAs($admin);
    expect(session()->getId())->not->toBe($oldSession);
    expect(session()->token())->not->toBe('previous-token');

    $this->get('/admin/dashboard')->assertOk();
    $loginToken = session()->token();
    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
    expect(session()->token())->not->toBe($loginToken);
});

test('gives the same login error and rate limits normalized failed attempts', function () {
    $admin = User::factory()->create(['phone' => '+628123456789', 'is_active' => false]);
    $invalid = 'Nomor telepon atau kata sandi salah.';
    $this->from('/login')->post('/login', ['phone' => $admin->phone, 'password' => 'password'])
        ->assertSessionHasErrors(['phone' => $invalid])->assertSessionMissing('_old_input.password');
    $this->from('/login')->post('/login', ['phone' => '+12025550123', 'password' => 'password'])
        ->assertSessionHasErrors(['phone' => $invalid]);

    foreach (range(1, 4) as $attempt) {
        $this->from('/login')->post('/login', ['phone' => '08123456789', 'password' => 'wrong'])
            ->assertSessionHasErrors(['phone' => $invalid]);
    }
    $this->from('/login')->post('/login', ['phone' => '+62 812 3456 789', 'password' => 'wrong'])
        ->assertSessionHasErrors(['phone' => 'Terlalu banyak percobaan masuk. Coba lagi sebentar.']);
    $this->assertGuest();
});

test('rate limits an IP across different phone numbers', function () {
    foreach (range(0, 29) as $number) {
        $this->from('/login')->post('/login', [
            'phone' => sprintf('+120255501%02d', $number),
            'password' => str_repeat('x', 129),
        ])->assertSessionHasErrors(['phone' => 'Nomor telepon atau kata sandi salah.']);
    }

    $this->from('/login')->post('/login', ['phone' => '+12025550130', 'password' => 'wrong'])
        ->assertSessionHasErrors(['phone' => 'Terlalu banyak percobaan masuk. Coba lagi sebentar.']);
});

test('expires database sessions after eight hours of inactivity', function () {
    $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', (int) config('session.lifetime'), app());
    $this->freezeTime(function () use ($handler): void {
        $handler->write('recent-admin-session', 'session fixture');
        $handler->write('expired-admin-session', 'session fixture');

        DB::table('sessions')->where('id', 'recent-admin-session')
            ->update(['last_activity' => now()->subMinutes(479)->timestamp]);
        DB::table('sessions')->where('id', 'expired-admin-session')
            ->update(['last_activity' => now()->subMinutes(481)->timestamp]);

        expect($handler->read('recent-admin-session'))->toBe('session fixture')
            ->and($handler->read('expired-admin-session'))->toBe('');
    });
});

test('manages accounts with validated canonical phone and hides private account fields', function () {
    $admin = User::factory()->create();
    $this->post('/login', ['phone' => $admin->phone, 'password' => 'password']);
    $payload = [
        'name' => '  Admin Uji  ',
        'phone' => '0812 3456 789',
        'password' => 'sandi panjang uji',
        'password_confirmation' => 'sandi panjang uji',
        'is_active' => false,
    ];
    $this->post('/admin/accounts', $payload)->assertRedirect('/admin/accounts');
    $account = User::query()->where('phone', '+628123456789')->firstOrFail();
    expect($account->name)->toBe('Admin Uji')
        ->and($account->is_active)->toBeTrue()
        ->and(Hash::check($payload['password'], $account->password))->toBeTrue();

    $this->from('/admin/accounts/create')->post('/admin/accounts', $payload)
        ->assertSessionHasErrors('phone')->assertSessionMissing('_old_input.password');
    $this->from('/admin/accounts/create')->post('/admin/accounts', [
        ...$payload, 'phone' => '+441234567890', 'password' => 'short',
    ])->assertSessionHasErrors('password');

    $version = $account->auth_version;
    $this->patch("/admin/accounts/{$account->id}", [
        'name' => 'Perbarui', 'phone' => '+12025550123', 'password' => '', 'password_confirmation' => '',
    ])
        ->assertRedirect('/admin/accounts');
    expect($account->refresh()->phone)->toBe('+12025550123')
        ->and(Hash::check($payload['password'], $account->password))->toBeTrue()
        ->and($account->auth_version)->toBe($version);
    $this->get('/admin/accounts')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/accounts/index')
        ->where('auth.user.id', $admin->id)
        ->missing('auth.user.phone')
        ->missing('accounts.data.0.password'));
});

test('prevents self password changes and deactivation, and revokes other admin sessions on password change and deactivation', function () {
    $actor = User::factory()->create();
    $account = User::factory()->create();
    $this->post('/login', ['phone' => $actor->phone, 'password' => 'password']);
    $this->from('/admin/accounts')->patch("/admin/accounts/{$actor->id}/status", ['is_active' => false])
        ->assertSessionHasErrors('is_active');
    $credentials = ['password' => 'sandi baru untuk uji', 'password_confirmation' => 'sandi baru untuk uji'];
    $this->from('/admin/accounts')->patch("/admin/accounts/{$actor->id}", [
        'name' => 'Ditolak', 'phone' => $actor->phone, ...$credentials,
    ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
    expect(Hash::check('password', $actor->refresh()->password))->toBeTrue()
        ->and($actor->name)->not->toBe('Ditolak');

    DB::table('sessions')->insert([
        'id' => 'fixture-session', 'user_id' => $account->id, 'payload' => '', 'last_activity' => now()->timestamp,
    ]);
    $this->from('/admin/accounts')->patch("/admin/accounts/{$account->id}", [
        'name' => 'Belum disimpan', 'phone' => $account->phone, ...$credentials, 'password_confirmation' => 'berbeda',
    ])->assertSessionHasErrors('password')
        ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    $this->assertDatabaseHas('sessions', ['user_id' => $account->id]);
    expect($account->refresh()->name)->not->toBe('Belum disimpan');

    $this->patch("/admin/accounts/{$account->id}", [
        'name' => 'Nama baru', 'phone' => $account->phone, ...$credentials,
    ])->assertRedirect('/admin/accounts');
    expect(Hash::check($credentials['password'], $account->refresh()->password))->toBeTrue()
        ->and($account->name)->toBe('Nama baru');
    $this->assertDatabaseMissing('sessions', ['user_id' => $account->id]);
    $this->get("/admin/accounts/{$account->id}/password")->assertNotFound();
    $versionAfterReset = $account->auth_version;

    $this->patch("/admin/accounts/{$account->id}/status", ['is_active' => false])
        ->assertRedirect('/admin/accounts');
    expect($account->refresh()->is_active)->toBeFalse();
    $this->patch("/admin/accounts/{$account->id}/status", ['is_active' => true])
        ->assertRedirect('/admin/accounts');
    $this->withSession(['admin_auth_version' => $versionAfterReset])->actingAs($account->refresh())
        ->get('/admin/accounts')->assertRedirect('/login');
    $this->assertGuest();
});

test('bootstraps only once and recovers the sole active admin through the CLI', function () {
    $this->artisan('amg:admin bootstrap')
        ->expectsQuestion('Nama admin', 'Admin Uji')
        ->expectsQuestion('Nomor telepon', '08123456789')
        ->expectsQuestion('Kata sandi', 'sandi pertama uji')
        ->expectsQuestion('Konfirmasi kata sandi', 'sandi pertama uji')
        ->assertSuccessful();
    $this->artisan('amg:admin bootstrap')->assertFailed();
    $admin = User::query()->sole();
    $this->artisan('amg:admin recover')
        ->expectsQuestion('Kata sandi', 'sandi pemulihan uji')
        ->expectsQuestion('Konfirmasi kata sandi', 'sandi pemulihan uji')
        ->assertSuccessful();
    expect(Hash::check('sandi pemulihan uji', $admin->refresh()->password))->toBeTrue();
    User::factory()->create();
    $this->artisan('amg:admin recover')->assertFailed();
});
