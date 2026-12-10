<?php

namespace App\Http\Controllers;

use App\Services\ReviewAnalytics;
use App\Services\ReviewFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class AdminAnalyticsController
{
    public function dashboard(Request $request, ReviewAnalytics $analytics): Response
    {
        return $analytics->snapshot(fn () => $this->dashboardReport($request, $analytics));
    }

    public function trainer(Request $request, string $trainer, ReviewAnalytics $analytics): Response
    {
        $id = filter_var($trainer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $analytics->snapshot(fn () => $this->trainerReport($request, $id, $analytics));
    }

    private function dashboardReport(Request $request, ReviewAnalytics $analytics): Response
    {
        $filters = new ReviewFilters($request->query->all());
        $report = $analytics->report($filters);
        $ranking = $report['groups'];
        unset($report['groups']);

        return Inertia::render('admin/dashboard', [
            ...$filters->formProps(),
            ...$report,
            'ranking' => $ranking,
            'comments' => $analytics->comments($filters)->limit(5)->get()->map($analytics->commentForDisplay(...)),
        ]);
    }

    private function trainerReport(Request $request, int $id, ReviewAnalytics $analytics): Response
    {
        $entry = DB::table('trainers')->where('id', $id)->firstOrFail(['id', 'name']);
        $filters = new ReviewFilters([...$request->query->all(), 'trainer_id' => (string) $id]);
        $report = $analytics->report($filters, trainerDetail: true);
        $breakdown = $report['groups'];
        unset($report['groups'], $report['distribution']);

        return Inertia::render('admin/trainers/evaluation', [
            ...$filters->formProps(),
            ...$report,
            'trainer' => $entry,
            'breakdown' => $breakdown,
            'comments' => $analytics->comments($filters)->paginate(15)->appends($filters->queryParameters())
                ->through($analytics->commentForDisplay(...)),
        ]);
    }
}
