import { Link } from '@inertiajs/react';
import { AdminLayout, AdminPagination, linkClass } from '@/components/admin-ui';
import type { Pagination } from '@/components/admin-ui';
import {
    ReviewComments,
    ReviewMetrics,
    ReviewTrend,
    ScoreComparison,
} from '@/components/analytics-panels';
import type {
    QuestionScore,
    ReviewComment,
    Score,
    ScoreGroup,
    Trend,
} from '@/components/analytics-panels';
import { reportQuery, ReviewFilterForm } from '@/components/review-filter-form';
import type { ReviewFilterProps } from '@/components/review-filter-form';

export default function Evaluation({
    trainer,
    summary,
    trend,
    grain,
    questions,
    breakdown,
    comments,
    ...filters
}: ReviewFilterProps & {
    trainer: { id: number; name: string };
    summary: Score;
    trend: Trend[];
    grain: 'day' | 'month';
    questions: QuestionScore[];
    breakdown: ScoreGroup[];
    comments: Pagination & { data: ReviewComment[] };
}) {
    return (
        <AdminLayout title={`Evaluasi trainer · ${trainer.name}`}>
            <Link
                className={`${linkClass} mb-3`}
                href={`/admin/dashboard${reportQuery({ ...filters.filters, trainer_id: undefined })}`}
            >
                Kembali ke Dashboard
            </Link>
            <ReviewFilterForm
                {...filters}
                path={`/admin/trainers/${trainer.id}/evaluation`}
                trainerDetail
            />
            {Object.keys(filters.filterErrors).length === 0 && (
                <div className="space-y-5">
                    <ReviewMetrics summary={summary} />
                    {summary.count > 0 && (
                        <>
                            <ReviewTrend data={trend} grain={grain} />
                            <div className="grid gap-5 xl:grid-cols-2">
                                <ScoreComparison
                                    title="Perbandingan training"
                                    label="Training"
                                    countLabel="Evaluasi"
                                    data={breakdown}
                                />
                                <ScoreComparison
                                    title="Rata-rata per pertanyaan"
                                    label="Pertanyaan"
                                    countLabel="Jawaban"
                                    data={questions.map((item) => ({
                                        ...item,
                                        name: `${item.name} (versi ${item.version})`,
                                    }))}
                                />
                            </div>
                            <ReviewComments
                                title="Komentar"
                                comments={comments.data}
                            >
                                <AdminPagination
                                    page={comments}
                                    label="Halaman komentar"
                                />
                            </ReviewComments>
                        </>
                    )}
                </div>
            )}
        </AdminLayout>
    );
}
