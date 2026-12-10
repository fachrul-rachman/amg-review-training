import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Star } from 'lucide-react';
import { AdminLayout, linkClass } from '@/components/admin-ui';
import { reviewDate, trainingDateLabel } from '@/lib/reviews';
import type { ReviewSummary } from '@/lib/reviews';

type Answer = { id: number; question_text_snapshot: string; rating: number };
type Event = {
    id: number;
    action: 'hide' | 'restore';
    reason: string | null;
    occurred_at: string;
    admin_name: string;
};

const card =
    'min-w-0 rounded-xl border border-slate-200 bg-surface p-4 shadow-xs sm:p-5';

export default function Show({
    review,
    answers,
    history,
}: {
    review: ReviewSummary & { comment: string | null };
    answers: Answer[];
    history: Event[];
}) {
    const query = usePage().url.split('?')[1];

    return (
        <AdminLayout
            title={`Evaluasi #${review.id}`}
            action={
                <Link
                    className={`${linkClass} gap-2 text-sm`}
                    href={`/admin/reviews${query ? `?${query}` : ''}`}
                >
                    <ArrowLeft size={17} aria-hidden="true" />
                    Kembali ke daftar
                </Link>
            }
        >
            <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.65fr)]">
                <div className="space-y-4">
                    <section
                        aria-labelledby="training-heading"
                        className={card}
                    >
                        <h2
                            id="training-heading"
                            className="mb-4 text-lg font-semibold"
                        >
                            Data training
                        </h2>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <dt className="text-sm font-medium text-slate-600">
                                    Training
                                </dt>
                                <dd className="font-semibold wrap-anywhere">
                                    {review.training_name_snapshot}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm font-medium text-slate-600">
                                    Trainer
                                </dt>
                                <dd className="font-semibold wrap-anywhere">
                                    {review.trainer_name_snapshot}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm font-medium text-slate-600">
                                    Tanggal training
                                </dt>
                                <dd>
                                    {review.training_date ? (
                                        <time dateTime={review.training_date}>
                                            {trainingDateLabel.format(
                                                new Date(review.training_date),
                                            )}
                                        </time>
                                    ) : (
                                        'Belum tercatat'
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm font-medium text-slate-600">
                                    Tanggal kirim (WIB)
                                </dt>
                                <dd>
                                    <time dateTime={review.submitted_at}>
                                        {reviewDate.format(
                                            new Date(review.submitted_at),
                                        )}
                                    </time>
                                </dd>
                            </div>
                        </dl>
                    </section>
                    <section aria-labelledby="comment-heading" className={card}>
                        <h2
                            id="comment-heading"
                            className="mb-3 text-lg font-semibold"
                        >
                            Komentar / Saran
                        </h2>
                        <p className="wrap-anywhere whitespace-pre-wrap text-slate-700">
                            {review.comment ?? 'Tidak ada komentar.'}
                        </p>
                    </section>
                </div>
                <section aria-labelledby="answer-heading" className={card}>
                    <h2
                        id="answer-heading"
                        className="mb-3 text-lg font-semibold"
                    >
                        Penilaian
                    </h2>
                    <ol className="divide-y divide-slate-100">
                        {answers.map((answer, index) => (
                            <li
                                className="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                                key={answer.id}
                            >
                                <span className="grid size-7 shrink-0 place-items-center rounded-lg bg-blue-50 text-sm font-semibold text-blue-800">
                                    {index + 1}
                                </span>
                                <div className="flex min-w-0 flex-1 flex-wrap items-start justify-between gap-x-3 gap-y-1">
                                    <p className="min-w-0 flex-1 wrap-anywhere">
                                        {answer.question_text_snapshot}
                                    </p>
                                    <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-sm font-semibold text-amber-900">
                                        <Star size={14} aria-hidden="true" />
                                        <span className="sr-only">Nilai </span>
                                        {answer.rating} / 5
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
            {history.length > 0 && (
                <section
                    aria-labelledby="history-heading"
                    className={`${card} mt-4`}
                >
                    <h2
                        id="history-heading"
                        className="mb-2 text-lg font-semibold"
                    >
                        Riwayat moderasi sebelumnya
                    </h2>
                    <ol className="divide-y divide-slate-200">
                        {history.map((event) => (
                            <li className="py-3 wrap-anywhere" key={event.id}>
                                <p className="font-medium">
                                    {event.action === 'hide'
                                        ? 'Disembunyikan'
                                        : 'Dipulihkan'}
                                </p>
                                <p className="text-sm text-slate-700">
                                    {event.admin_name} ·{' '}
                                    <time dateTime={event.occurred_at}>
                                        {reviewDate.format(
                                            new Date(event.occurred_at),
                                        )}{' '}
                                        WIB
                                    </time>
                                </p>
                                {event.reason && (
                                    <p className="mt-1 whitespace-pre-wrap">
                                        {event.reason}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            )}
        </AdminLayout>
    );
}
