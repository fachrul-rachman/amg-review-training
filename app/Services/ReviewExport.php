<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Throwable;

final class ReviewExport
{
    public function __construct(private readonly ReviewAnalytics $analytics) {}

    public function create(ReviewFilters $filters, CarbonImmutable $generatedAt): string
    {
        $directory = storage_path('app/private/exports');
        File::ensureDirectoryExists($directory, 0700);
        $path = tempnam($directory, 'amg-');
        if ($path === false || realpath(dirname($path)) !== realpath($directory)) {
            if ($path !== false) {
                File::delete($path);
            }

            throw new RuntimeException('Could not create a private export file.');
        }

        $workspace = $path.'-work';
        try {
            File::ensureDirectoryExists($workspace, 0700);
            $writer = new Writer(new Options(
                SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY: false,
                tempFolder: $workspace,
            ));
            $writer->openToFile($path);
            try {
                $this->analytics->snapshot(fn () => $this->populate($writer, $filters, $generatedAt));
            } finally {
                $writer->close();
            }
            clearstatcache(true, $path);
        } catch (Throwable $error) {
            unset($writer);
            File::delete($path);

            throw $error;
        } finally {
            File::deleteDirectory($workspace);
        }

        return $path;
    }

    private function populate(Writer $writer, ReviewFilters $filters, CarbonImmutable $generatedAt): void
    {
        $date = new Style(format: 'dd/mm/yyyy hh:mm:ss');
        $score = new Style(format: '0.00');
        $wrapped = new Style(shouldWrapText: true);
        $summary = $writer->getCurrentSheet();
        $this->configureSheet($summary, 'Ringkasan', 6, [24, 47, 20, 16]);

        $parameters = $filters->queryParameters();
        $trainer = isset($parameters['trainer_id']) ? DB::table('trainers')->where('id', $parameters['trainer_id'])->value('name') : 'Semua trainer';
        $training = isset($parameters['training_id']) ? DB::table('trainings')->where('id', $parameters['training_id'])->value('name') : 'Semua training';
        $from = $filters->localDate('from')?->format('d/m/Y') ?? 'Awal data';
        $to = $filters->localDate('to')?->format('d/m/Y') ?? 'Akhir data';
        $this->writeRow($writer, ['Dibuat pada (WIB)', $generatedAt], [1 => $date]);
        $this->writeRow($writer, ['Periode kirim (WIB)', "$from s.d. $to"]);
        $this->writeRow($writer, ['Trainer', (string) $trainer]);
        $this->writeRow($writer, ['Training', (string) $training]);
        $writer->addRow(new Row([]));
        $this->header($writer, ['Peringkat', 'Trainer', 'Jumlah evaluasi', 'Rata-rata']);
        $ranking = $this->analytics->report($filters)['groups'];
        foreach ($ranking as $index => $entry) {
            $this->writeRow($writer, [$index + 1, $entry['name'], $entry['count'], $entry['score']], [3 => $score]);
        }
        $summary->setAutoFilter(new AutoFilter(0, 6, 3, 6 + count($ranking)));

        $answers = $writer->addNewSheetAndMakeItCurrent();
        $this->configureSheet($answers, 'Detail Penilaian', 1, [14, 25, 30, 30, 56, 10, 9, 22]);
        $this->header($writer, ['ID evaluasi', 'Tanggal kirim (WIB)', 'Trainer', 'Training', 'Pertanyaan', 'Versi', 'Nilai', 'Rata-rata evaluasi']);
        $comments = $writer->addNewSheetAndMakeItCurrent();
        $this->configureSheet($comments, 'Ulasan', 1, [14, 25, 30, 30, 22, 60]);
        $this->header($writer, ['ID evaluasi', 'Tanggal kirim (WIB)', 'Trainer', 'Training', 'Rata-rata evaluasi', 'Komentar']);

        $answerRow = $commentRow = 1;
        $this->analytics->scoredReviews($filters)->chunkById(250, function ($batch) use ($writer, $answers, $comments, $date, $score, $wrapped, &$answerRow, &$commentRow): void {
            $metadata = [];
            $writer->setCurrentSheet($comments);
            foreach ($batch as $review) {
                $metadata[$review->id] = [
                    $review->id,
                    CarbonImmutable::parse($review->submitted_at)->setTimezone('Asia/Jakarta'),
                    $review->trainer_name_snapshot,
                    $review->training_name_snapshot,
                ];
                if ($review->comment !== null) {
                    $this->writeRow($writer, [
                        ...$metadata[$review->id],
                        $review->score !== null ? (float) $review->score : null,
                        $review->comment,
                    ], [1 => $date, 4 => $score, 5 => $wrapped]);
                    $commentRow++;
                }
            }

            $writer->setCurrentSheet($answers);
            $scores = $batch->pluck('score', 'id');
            $rows = DB::table('review_answers as a')->join('question_versions as v', 'v.id', '=', 'a.question_version_id')
                ->whereIntegerInRaw('a.review_id', array_keys($metadata))
                ->select(['a.id', 'a.review_id', 'a.question_text_snapshot', 'a.rating', 'v.version_no'])
                ->lazyById(1000, 'a.id', 'id');
            foreach ($rows as $answer) {
                $this->writeRow($writer, [
                    ...$metadata[$answer->review_id],
                    $answer->question_text_snapshot,
                    $answer->version_no,
                    $answer->rating,
                    (float) $scores[$answer->review_id],
                ], [1 => $date, 4 => $wrapped, 7 => $score]);
                $answerRow++;
            }
        });
        $answers->setAutoFilter(new AutoFilter(0, 1, 7, $answerRow));
        $comments->setAutoFilter(new AutoFilter(0, 1, 5, $commentRow));
        $writer->setCurrentSheet($summary);
    }

    /**
     * @param  positive-int  $headerRow
     * @param  list<int>  $widths
     */
    private function configureSheet(Sheet $sheet, string $title, int $headerRow, array $widths): void
    {
        $sheet->setName($title);
        $sheet->setSheetView(new SheetView(freezeRow: $headerRow + 1));
        foreach ($widths as $index => $width) {
            $sheet->setColumnWidth($width, $index + 1);
        }
    }

    /** @param list<string> $labels */
    private function header(Writer $writer, array $labels): void
    {
        $style = new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: '07678B');
        $writer->addRow(new Row(array_map(static fn (string $label) => new StringCell($label, $style), $labels), height: 23));
    }

    /**
     * @param  list<string|int|float|DateTimeInterface|null>  $values
     * @param  array<non-negative-int, Style>  $styles
     */
    private function writeRow(Writer $writer, array $values, array $styles = []): void
    {
        abort_if($writer->getCurrentSheet()->getWrittenRowCount() >= 1_048_576, 422,
            'Laporan melebihi batas baris XLSX. Persempit filter di dasbor.');

        $cells = [];
        foreach ($values as $index => $value) {
            $style = $styles[$index] ?? null;
            $cells[] = is_string($value) ? new StringCell($value, $style) : Cell::fromValue($value, $style);
        }
        $writer->addRow(new Row($cells));
    }
}
