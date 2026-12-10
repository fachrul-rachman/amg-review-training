<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

uses(RefreshDatabase::class);

test('exports every filtered review including previously hidden reviews with matching ranking, snapshots and inert text', function () {
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $trainer = DB::table('trainers')->insertGetId(['name' => '=Trainer sekarang', 'is_active' => false]);
    $training = DB::table('trainings')->insertGetId(['name' => 'Training sekarang', 'is_active' => false]);
    $other = DB::table('trainings')->insertGetId(['name' => 'Training lain']);
    $question = DB::table('questions')->insertGetId(['sort_order' => 1]);
    $version = DB::table('question_versions')->insertGetId(['question_id' => $question, 'version_no' => 2, 'text' => 'Pertanyaan versi kedua', 'created_at' => now()]);
    $secondQuestion = DB::table('questions')->insertGetId(['sort_order' => 2]);
    $secondVersion = DB::table('question_versions')->insertGetId(['question_id' => $secondQuestion, 'version_no' => 1, 'text' => 'Pertanyaan lain', 'created_at' => now()]);

    $makeReview = function (string $date, int $trainingId, ?string $comment, bool $hidden = false) use ($trainer, $question, $version, $secondQuestion, $secondVersion): int {
        $review = DB::table('reviews')->insertGetId([
            'trainer_id' => $trainer, 'training_id' => $trainingId, 'submitted_at' => $date, 'is_hidden' => $hidden,
            'trainer_name_snapshot' => '+Trainer dulu', 'training_name_snapshot' => '@Training dulu',
            'comment' => $comment, 'submission_key' => hash('sha256', Str::random()),
        ]);
        DB::table('review_answers')->insert([
            'review_id' => $review, 'question_id' => $question, 'question_version_id' => $version,
            'question_text_snapshot' => '-Pertanyaan dulu', 'sort_order_snapshot' => 1, 'rating' => 5,
        ]);
        if ($comment === '=1+1') {
            DB::table('review_answers')->insert([
                'review_id' => $review, 'question_id' => $secondQuestion, 'question_version_id' => $secondVersion,
                'question_text_snapshot' => 'Pertanyaan lain', 'sort_order_snapshot' => 2, 'rating' => 4,
            ]);
        }

        return $review;
    };
    $first = $makeReview('2026-12-09 17:00:00+00', $training, '=1+1');
    $makeReview('2026-12-12 16:59:59+00', $training, " \n ");
    for ($i = 1; $i <= 25; $i++) {
        $makeReview('2026-12-11 05:00:00+00', $training, "Komentar $i");
    }
    $legacy = $makeReview('2026-12-11 05:00:00+00', $training, 'Komentar lama', true);
    $makeReview('2026-12-09 16:59:59+00', $training, 'Terlalu awal');
    $makeReview('2026-12-12 17:00:00+00', $training, 'Terlambat');
    $makeReview('2026-12-11 05:00:00+00', $other, 'Training lain');
    $query = "from=2026-12-10&to=2026-12-12&training_id=$training&trainer_id=$trainer";
    $expected = (27 * 5 + 4.5) / 28;
    $this->get("/admin/dashboard?$query")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('ranking.0.count', 28)->where('ranking.0.score', fn ($score) => abs($score - $expected) < 0.000001));
    $response = $this->get("/admin/reports/export?$query&page=2")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertDownload();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $file = $response->baseResponse;
    expect($file)->toBeInstanceOf(BinaryFileResponse::class);
    $path = $file->getFile()->getPathname();
    $workbook = null;
    try {
        expect(realpath(dirname($path)))->toBe(realpath(storage_path('app/private/exports')));
        $workbook = (new Xlsx)->load($path);
        expect($workbook->getSheetNames())->toBe(['Ringkasan', 'Detail Penilaian', 'Ulasan']);
        [$summary, $answers, $comments] = $workbook->getAllSheets();
        expect((string) $summary->getCell('B7')->getValue())->toBe('=Trainer sekarang')
            ->and($summary->getCell('B7')->getDataType())->toBeIn([DataType::TYPE_STRING, DataType::TYPE_INLINE])
            ->and($summary->getCell('C7')->getValue())->toBe(28)
            ->and($summary->getCell('D7')->getValue())->toEqualWithDelta($expected, 0.000001)
            ->and($summary->getStyle('D7')->getNumberFormat()->getFormatCode())->toBe('0.00')
            ->and($summary->getFreezePane())->toBe('A7')
            ->and($summary->getAutoFilter()->getRange())->toBe('A6:D7');
        expect($answers->getHighestDataRow())->toBe(30)
            ->and($answers->getCell('A2')->getValue())->toBe($first)
            ->and(Date::excelToDateTimeObject($answers->getCell('B2')->getValue())->format('Y-m-d H:i:s'))->toBe('2026-12-10 00:00:00')
            ->and((string) $answers->getCell('C2')->getValue())->toBe('+Trainer dulu')
            ->and((string) $answers->getCell('D2')->getValue())->toBe('@Training dulu')
            ->and((string) $answers->getCell('E2')->getValue())->toBe('-Pertanyaan dulu')
            ->and($answers->getCell('F2')->getValue())->toBe(2)
            ->and($answers->getCell('G2')->getValue())->toBe(5)
            ->and($answers->getCell('H2')->getValue())->toBe(4.5);
        expect($comments->getHighestDataRow())->toBe(28)
            ->and($comments->getCell('A28')->getValue())->toBe($legacy)
            ->and((string) $comments->getCell('F28')->getValue())->toBe('Komentar lama')
            ->and((string) $comments->getCell('F2')->getValue())->toBe('=1+1')
            ->and($comments->getCell('F2')->getDataType())->toBeIn([DataType::TYPE_STRING, DataType::TYPE_INLINE])
            ->and($comments->getStyle('F2')->getAlignment()->getWrapText())->toBeTrue();
    } finally {
        $workbook?->disconnectWorksheets();
        ob_start();
        try {
            $file->sendContent();
        } finally {
            ob_end_clean();
        }
    }
    expect(file_exists($path))->toBeFalse();
});

test('requires an active admin and refuses invalid filters without exporting a larger dataset', function () {
    $this->get('/admin/reports/export')->assertRedirect('/login');
    $admin = User::factory()->create(['is_active' => false])->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $this->get('/admin/reports/export')->assertRedirect('/login');

    $active = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $active->auth_version])->actingAs($active);
    $this->get('/admin/reports/export?trainer_id%5B%5D=1&from=2026-12-31&to=2026-12-10')->assertStatus(422);
});

test('exports three header-only sheets when no reviews match', function () {
    $admin = User::factory()->create()->refresh();
    $this->withSession(['admin_auth_version' => $admin->auth_version])->actingAs($admin);
    $response = $this->get('/admin/reports/export?from=2026-12-10')->assertOk()->assertDownload();
    $path = $response->baseResponse->getFile()->getPathname();
    try {
        $workbook = (new Xlsx)->load($path);
        expect($workbook->getSheetNames())->toBe(['Ringkasan', 'Detail Penilaian', 'Ulasan'])
            ->and($workbook->getSheet(0)->getHighestDataRow())->toBe(6)
            ->and($workbook->getSheet(1)->getHighestDataRow())->toBe(1)
            ->and($workbook->getSheet(2)->getHighestDataRow())->toBe(1);
        $workbook->disconnectWorksheets();
    } finally {
        unlink($path);
    }
});
