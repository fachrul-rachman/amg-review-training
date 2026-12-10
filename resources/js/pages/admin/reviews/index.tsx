import { Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    ClipboardList,
    Clock3,
    GraduationCap,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import {
    AdminLayout,
    AdminPagination,
    FieldError,
    inputClass,
} from '@/components/admin-ui';
import type { Pagination } from '@/components/admin-ui';
import { ReviewDatePicker } from '@/components/review-date-picker';
import type { ReviewFilterProps } from '@/components/review-filter-form';
import { reviewDate, trainingDateLabel } from '@/lib/reviews';
import type { ReviewSummary } from '@/lib/reviews';

const listPath = '/admin/reviews';
const integer = new Intl.NumberFormat('id-ID');
type Filters = Partial<
    Record<'training_date' | 'trainer_id' | 'training_id', string>
>;
type Props = Pick<ReviewFilterProps, 'trainers' | 'trainings'> & {
    today: string;
    filters: Filters;
    filterErrors: Partial<Record<keyof Filters, string[]>>;
    reviews: Pagination & { data: ReviewSummary[]; total: number };
};

function filterQuery(filters: Filters) {
    const query = new URLSearchParams();
    for (const field of [
        'training_date',
        'training_id',
        'trainer_id',
    ] as const) {
        if (filters[field]) query.set(field, filters[field]);
    }
    return query;
}

export default function Index({
    reviews,
    filters,
    filterErrors,
    trainers,
    trainings,
    today,
}: Props) {
    const [pending, setPending] = useState<Filters | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const shown = pending ?? filters;
    const selectedDate = shown.training_date ?? today;
    const hasErrors = Object.keys(filterErrors).length > 0;
    const detailQuery = filterQuery(filters);
    if (reviews.current_page > 1)
        detailQuery.set('page', String(reviews.current_page));

    function apply(next: Filters) {
        const query = filterQuery(next);
        setLoadFailed(false);
        router.get(
            query.size ? `${listPath}?${query}` : listPath,
            {},
            {
                replace: true,
                preserveState: true,
                preserveScroll: true,
                onStart: () => setPending(next),
                onFinish: () => setPending(null),
                onNetworkError: () => {
                    setLoadFailed(true);
                    return false;
                },
            },
        );
    }

    return (
        <AdminLayout title="Evaluasi">
            <section
                aria-label="Filter evaluasi"
                className="mb-5 rounded-xl border border-slate-200 bg-surface p-4 shadow-xs sm:p-5"
            >
                <div className="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(14rem,1.2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <div className="min-w-0 space-y-1">
                        <ReviewDatePicker
                            mode="day"
                            today={today}
                            value={selectedDate}
                            error={filterErrors.training_date?.[0]}
                            onChange={(training_date) =>
                                apply({ ...shown, training_date })
                            }
                        />
                    </div>
                    {(
                        [
                            ['training_id', 'Training', trainings],
                            ['trainer_id', 'Trainer', trainers],
                        ] as const
                    ).map(([field, label, options]) => (
                        <div key={field} className="min-w-0 space-y-1">
                            <label
                                htmlFor={field}
                                className="block text-sm font-semibold"
                            >
                                {label}
                            </label>
                            <select
                                id={field}
                                className={`${inputClass} cursor-pointer text-sm`}
                                value={shown[field] ?? ''}
                                aria-invalid={Boolean(filterErrors[field])}
                                aria-describedby={
                                    filterErrors[field]
                                        ? `${field}-error`
                                        : undefined
                                }
                                onChange={(event) =>
                                    apply({
                                        ...shown,
                                        [field]: event.target.value,
                                    })
                                }
                            >
                                <option value="">Semua</option>
                                {options.map(({ id, name }) => (
                                    <option key={id} value={id}>
                                        {name}
                                    </option>
                                ))}
                            </select>
                            <FieldError
                                id={`${field}-error`}
                                message={filterErrors[field]?.[0]}
                            />
                        </div>
                    ))}
                    <button
                        type="button"
                        className="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand lg:mt-6"
                        onClick={() => apply({})}
                    >
                        <RotateCcw size={16} aria-hidden="true" />
                        Reset filter
                    </button>
                </div>
                <FieldError
                    message={
                        loadFailed
                            ? 'Data belum diperbarui. Pilih filter kembali untuk mencoba lagi.'
                            : undefined
                    }
                />
            </section>
            <section
                aria-labelledby="review-results"
                aria-busy={pending !== null}
            >
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="review-results" className="text-lg font-semibold">
                        Daftar evaluasi
                    </h2>
                    <p role="status" className="text-sm text-slate-600">
                        {pending
                            ? 'Memperbarui data…'
                            : hasErrors
                              ? ''
                              : `${integer.format(reviews.total)} evaluasi`}
                    </p>
                </div>
                {hasErrors ? (
                    <p className="rounded-xl border border-slate-200 bg-surface p-5 text-slate-700">
                        Perbaiki filter untuk melihat evaluasi.
                    </p>
                ) : reviews.data.length > 0 ? (
                    <ul className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                        {reviews.data.map((review) => (
                            <li key={review.id} className="min-w-0">
                                <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-surface p-4 shadow-xs sm:p-5">
                                    <div className="mb-3 flex items-start gap-3">
                                        <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700">
                                            <ClipboardList
                                                size={18}
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <div className="min-w-0">
                                            <h3 className="font-semibold wrap-anywhere">
                                                {review.training_name_snapshot}
                                            </h3>
                                            <p className="mt-1 flex items-start gap-1.5 text-sm wrap-anywhere text-slate-700">
                                                <GraduationCap
                                                    size={16}
                                                    className="mt-0.5 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    <span className="sr-only">
                                                        Trainer{' '}
                                                    </span>
                                                    {
                                                        review.trainer_name_snapshot
                                                    }
                                                </span>
                                            </p>
                                        </div>
                                    </div>
                                    <div className="space-y-1.5 text-sm text-slate-600">
                                        <p className="flex items-center gap-2">
                                            <CalendarDays
                                                size={16}
                                                className="shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                Training{' '}
                                                {review.training_date ? (
                                                    <time
                                                        dateTime={
                                                            review.training_date
                                                        }
                                                    >
                                                        {trainingDateLabel.format(
                                                            new Date(
                                                                review.training_date,
                                                            ),
                                                        )}
                                                    </time>
                                                ) : (
                                                    'belum tercatat'
                                                )}
                                            </span>
                                        </p>
                                        <p className="flex items-center gap-2">
                                            <Clock3
                                                size={16}
                                                className="shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                Dikirim{' '}
                                                <time
                                                    dateTime={
                                                        review.submitted_at
                                                    }
                                                >
                                                    {reviewDate.format(
                                                        new Date(
                                                            review.submitted_at,
                                                        ),
                                                    )}
                                                </time>{' '}
                                                WIB
                                            </span>
                                        </p>
                                    </div>
                                    <div className="mt-auto pt-3">
                                        <Link
                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-md text-sm font-semibold text-review-blue underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                            href={`${listPath}/${review.id}?${detailQuery}`}
                                        >
                                            Lihat detail{' '}
                                            <span className="sr-only">
                                                evaluasi #{review.id}
                                            </span>
                                            <ArrowRight
                                                size={16}
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </div>
                                </article>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className="rounded-xl border border-slate-200 bg-surface p-6 text-slate-700">
                        {filters.training_date === today &&
                        !filters.trainer_id &&
                        !filters.training_id
                            ? 'Belum ada evaluasi untuk training hari ini.'
                            : 'Belum ada evaluasi yang sesuai.'}
                    </div>
                )}
                <AdminPagination page={reviews} label="Halaman evaluasi" />
            </section>
        </AdminLayout>
    );
}
