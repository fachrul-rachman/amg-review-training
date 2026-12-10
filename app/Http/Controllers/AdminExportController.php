<?php

namespace App\Http\Controllers;

use App\Services\ReviewExport;
use App\Services\ReviewFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class AdminExportController
{
    public function __invoke(Request $request, ReviewExport $export): BinaryFileResponse
    {
        $filters = new ReviewFilters($request->query->all());
        abort_unless($filters->isValid(), 422, 'Periksa filter di dasbor sebelum mengunduh laporan.');

        $generatedAt = CarbonImmutable::now('Asia/Jakarta');
        $path = $export->create($filters, $generatedAt);
        try {
            return response()->download($path, 'evaluasi-training-amg-'.$generatedAt->format('Ymd-His').'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend();
        } catch (Throwable $error) {
            File::delete($path);

            throw $error;
        }
    }
}
