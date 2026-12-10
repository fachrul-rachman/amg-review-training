import { Link, router } from '@inertiajs/react';
import {
    BookOpen,
    ChartColumn,
    ChevronDown,
    ClipboardList,
    FileSpreadsheet,
    LayoutDashboard,
    Medal,
    MessageSquare,
    RotateCcw,
    Star,
    Trophy,
} from 'lucide-react';
import { useState } from 'react';
import {
    AdminLayout,
    buttonClass,
    FieldError,
    inputClass,
    linkClass,
} from '@/components/admin-ui';
import {
    AnalyticsPanel,
    AnalyticsTable,
    RatingDistribution,
    ReviewComments,
    ReviewTrend,
    ScoreComparison,
    scoreText,
} from '@/components/analytics-panels';
import type {
    QuestionScore,
    ReviewComment,
    Score,
    ScoreGroup,
    Trend,
} from '@/components/analytics-panels';
import { ReviewDatePicker } from '@/components/review-date-picker';
import { reportQuery } from '@/components/review-filter-form';
import type { ReviewFilterProps } from '@/components/review-filter-form';

type DashboardProps = ReviewFilterProps & {
    summary: Score;
    ranking: ScoreGroup[];
    trainingScores: ScoreGroup[];
    trend: Trend[];
    grain: 'day' | 'month';
    questions: QuestionScore[];
    distribution: number[];
    comments: ReviewComment[];
};

const path = '/admin/dashboard';
const integer = new Intl.NumberFormat('id-ID');
const tabs = [
    { id: 'overview', label: 'Overview', icon: LayoutDashboard },
    { id: 'materi', label: 'Materi', icon: ChartColumn },
    { id: 'komentar', label: 'Komentar', icon: MessageSquare },
] as const;
const medalColors = [
    'bg-amber-100 text-amber-900',
    'bg-slate-100 text-slate-800',
    'bg-orange-100 text-orange-900',
];

function DashboardOverview({
    summary,
    ranking,
    trainingScores,
    trend,
    grain,
    questions,
    distribution,
    query,
}: Omit<DashboardProps, keyof ReviewFilterProps | 'comments'> & {
    query: string;
}) {
    const [showStats, setShowStats] = useState(false);
    const trainer = ranking[0];
    const training = trainingScores[0];
    const metrics = [
        {
            label: 'Total evaluasi',
            value: integer.format(summary.count),
            icon: ClipboardList,
        },
        {
            label: 'Rata-rata nilai',
            value: scoreText(summary.score),
            detail: summary.score === null ? undefined : 'Skala 1–5',
            icon: Star,
        },
        {
            label: 'Trainer terbaik',
            value: trainer?.name ?? 'Belum ada penilaian',
            detail:
                trainer &&
                `${scoreText(trainer.score)} / 5 · ${integer.format(trainer.count)} evaluasi`,
            icon: Trophy,
        },
        {
            label: 'Training terbaik',
            value: training?.name ?? 'Belum ada penilaian',
            detail:
                training &&
                `${scoreText(training.score)} / 5 · ${integer.format(training.count)} evaluasi`,
            icon: BookOpen,
        },
    ];

    return (
        <div className="space-y-5">
            <dl className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {metrics.map(({ label, value, detail, icon: Icon }) => (
                    <div
                        key={label}
                        className="min-w-0 rounded-xl border border-slate-200 bg-surface p-4 shadow-xs sm:p-5"
                    >
                        <dt className="flex items-center gap-2.5 text-sm font-semibold text-slate-700">
                            <span
                                className={`grid size-9 shrink-0 place-items-center rounded-lg ${Icon === Trophy ? 'bg-amber-100 text-amber-900' : 'bg-blue-50 text-blue-700'}`}
                            >
                                <Icon size={19} aria-hidden="true" />
                            </span>
                            {label}
                        </dt>
                        <dd className="mt-3 text-xl leading-tight font-bold wrap-anywhere sm:text-2xl">
                            {value}
                        </dd>
                        {detail && (
                            <dd className="mt-2 text-sm text-slate-600">
                                {detail}
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
            <AnalyticsPanel title="Peringkat trainer">
                {ranking.length ? (
                    <AnalyticsTable
                        title="Data peringkat trainer"
                        columns={[
                            'Peringkat',
                            'Trainer',
                            'Rata-rata',
                            'Evaluasi',
                        ]}
                        rows={ranking.map(
                            ({ id, name, count, score }, index) => ({
                                id,
                                cells: [
                                    <span
                                        className={`inline-flex min-w-8 items-center justify-center gap-1 rounded-full px-2 py-1 font-bold tabular-nums ${medalColors[index] ?? 'bg-slate-50 text-slate-700'}`}
                                    >
                                        {index < medalColors.length && (
                                            <Medal
                                                size={15}
                                                aria-hidden="true"
                                            />
                                        )}
                                        {index + 1}
                                    </span>,
                                    <Link
                                        className={linkClass}
                                        href={`/admin/trainers/${id}/evaluation${query}`}
                                    >
                                        {name}
                                    </Link>,
                                    scoreText(score),
                                    integer.format(count),
                                ],
                            }),
                        )}
                    />
                ) : (
                    <p className="text-slate-600">Belum ada penilaian.</p>
                )}
            </AnalyticsPanel>
            {summary.count > 0 && (
                <details
                    className="group rounded-xl border border-slate-200 bg-surface"
                    open={showStats}
                    onToggle={(event) => setShowStats(event.currentTarget.open)}
                >
                    <summary className="flex cursor-pointer list-none items-center justify-between rounded-xl px-4 py-4 font-semibold focus-visible:outline-2 focus-visible:outline-brand sm:px-5">
                        Statistik tambahan
                        <ChevronDown
                            size={18}
                            className="group-open:rotate-180"
                            aria-hidden="true"
                        />
                    </summary>
                    {showStats && (
                        <div className="grid gap-4 px-4 pb-4 sm:px-5 2xl:grid-cols-2">
                            <ReviewTrend data={trend} grain={grain} />
                            <ScoreComparison
                                title="Rata-rata per pertanyaan"
                                label="Pertanyaan"
                                countLabel="Jawaban"
                                data={questions}
                            />
                            <RatingDistribution counts={distribution} />
                        </div>
                    )}
                </details>
            )}
        </div>
    );
}

export default function Dashboard({
    filters,
    filterErrors,
    trainers,
    trainings,
    comments,
    ...report
}: DashboardProps) {
    const [activeTab, setActiveTab] =
        useState<(typeof tabs)[number]['id']>('overview');
    const [pendingFilters, setPendingFilters] = useState<typeof filters | null>(
        null,
    );
    const [loadFailed, setLoadFailed] = useState(false);
    const shownFilters = pendingFilters ?? filters;
    const query = reportQuery(filters);
    const hasValidFilters = Object.keys(filterErrors).length === 0;
    const loading = pendingFilters !== null;

    function applyFilters(next: typeof filters) {
        if (reportQuery(next) === reportQuery(shownFilters) && hasValidFilters)
            return;
        setLoadFailed(false);
        router.get(
            `${path}${reportQuery(next)}`,
            {},
            {
                replace: true,
                preserveState: true,
                preserveScroll: true,
                onStart: () => setPendingFilters(next),
                onFinish: () => setPendingFilters(null),
                onNetworkError: () => {
                    setLoadFailed(true);
                    return false;
                },
            },
        );
    }

    return (
        <AdminLayout
            title="Dashboard"
            action={
                <a
                    className={`${buttonClass} gap-2 ${!hasValidFilters || loading ? 'pointer-events-none opacity-60' : ''}`}
                    href={
                        hasValidFilters && !loading
                            ? `/admin/reports/export${query}`
                            : undefined
                    }
                    aria-disabled={!hasValidFilters || loading}
                    download
                >
                    <FileSpreadsheet size={18} aria-hidden="true" />
                    Unduh XLSX
                </a>
            }
        >
            <section
                aria-label="Filter evaluasi"
                className="mb-5 rounded-xl border border-slate-200 bg-surface p-4 shadow-xs sm:p-5"
            >
                <div className="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(14rem,1.2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <div className="min-w-0 space-y-1">
                        <ReviewDatePicker
                            mode="range"
                            from={String(shownFilters.from ?? '')}
                            to={String(shownFilters.to ?? '')}
                            error={
                                filterErrors.from?.[0] ?? filterErrors.to?.[0]
                            }
                            onChange={(from, to) =>
                                applyFilters({ ...shownFilters, from, to })
                            }
                        />
                    </div>
                    {(
                        [
                            ['trainer_id', 'Trainer', trainers],
                            ['training_id', 'Training', trainings],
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
                                value={shownFilters[field] ?? ''}
                                aria-invalid={
                                    filterErrors[field] ? true : undefined
                                }
                                aria-describedby={
                                    filterErrors[field]
                                        ? `${field}-error`
                                        : undefined
                                }
                                onChange={(event) =>
                                    applyFilters({
                                        ...shownFilters,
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
                        onClick={() => applyFilters({})}
                    >
                        <RotateCcw size={16} aria-hidden="true" />
                        Reset filter
                    </button>
                </div>
                <div
                    role="status"
                    className={
                        loading ? 'mt-3 text-sm text-slate-600' : 'sr-only'
                    }
                >
                    {loading ? 'Memperbarui data…' : ''}
                </div>
                <FieldError
                    message={
                        loadFailed
                            ? 'Data belum diperbarui. Pilih filter kembali untuk mencoba lagi.'
                            : undefined
                    }
                />
            </section>
            <div
                role="tablist"
                aria-label="Bagian Dashboard"
                className="mb-5 flex w-fit max-w-full gap-1 rounded-xl border border-slate-200 bg-surface p-1"
            >
                {tabs.map(({ id, label, icon: Icon }, index) => (
                    <button
                        key={id}
                        id={`dashboard-tab-${id}`}
                        type="button"
                        role="tab"
                        aria-selected={activeTab === id}
                        aria-controls={`dashboard-panel-${id}`}
                        tabIndex={activeTab === id ? 0 : -1}
                        className="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-lg px-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-brand aria-selected:bg-blue-100 aria-selected:text-blue-900 sm:px-4"
                        onClick={() => setActiveTab(id)}
                        onKeyDown={(event) => {
                            const last = tabs.length - 1;
                            const targets: Record<string, number> = {
                                ArrowLeft: (index + last) % tabs.length,
                                ArrowRight: (index + 1) % tabs.length,
                                Home: 0,
                                End: last,
                            };
                            if (!(event.key in targets)) return;
                            event.preventDefault();
                            const target = tabs[targets[event.key]].id;
                            setActiveTab(target);
                            document
                                .getElementById(`dashboard-tab-${target}`)
                                ?.focus();
                        }}
                    >
                        <Icon
                            size={17}
                            className="hidden shrink-0 sm:block"
                            aria-hidden="true"
                        />
                        {label}
                    </button>
                ))}
            </div>
            {tabs.map(({ id }) => (
                <section
                    key={id}
                    role="tabpanel"
                    id={`dashboard-panel-${id}`}
                    aria-labelledby={`dashboard-tab-${id}`}
                    aria-busy={loading}
                    hidden={activeTab !== id}
                    tabIndex={0}
                    className="rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand"
                >
                    {activeTab === id &&
                        (hasValidFilters ? (
                            <>
                                {id === 'overview' && (
                                    <DashboardOverview
                                        {...report}
                                        query={query}
                                    />
                                )}
                                {id === 'materi' &&
                                    (report.trainingScores.length ? (
                                        <ScoreComparison
                                            title="Rata-rata nilai per training"
                                            label="Training"
                                            countLabel="Evaluasi"
                                            data={report.trainingScores}
                                            columns
                                        />
                                    ) : (
                                        <AnalyticsPanel title="Rata-rata nilai per training">
                                            <p>Belum ada penilaian.</p>
                                        </AnalyticsPanel>
                                    ))}
                                {id === 'komentar' && (
                                    <ReviewComments
                                        title="Komentar terbaru"
                                        comments={comments}
                                        chips
                                    />
                                )}
                            </>
                        ) : (
                            <p className="text-slate-700">
                                Perbaiki filter untuk melihat data.
                            </p>
                        ))}
                </section>
            ))}
        </AdminLayout>
    );
}
