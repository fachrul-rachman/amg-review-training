import type { PropsWithChildren, ReactNode } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { reviewDate } from '@/lib/reviews';

export type Score = { count: number; score: number | null };
export type ScoreGroup = {
    id: number;
    name: string;
    count: number;
    score: number;
};
export type QuestionScore = ScoreGroup & { version: number };
export type Trend = Score & { bucket: string };
export type ReviewComment = {
    id: number;
    submitted_at: string;
    trainer_name_snapshot: string;
    training_name_snapshot: string;
    comment: string;
};

const tone = '#07678b';
const ticks = [1, 2, 3, 4, 5];
const integer = new Intl.NumberFormat('id-ID');
const decimal = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const day = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const month = new Intl.DateTimeFormat('id-ID', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

export function scoreText(score: number | null) {
    return score === null ? 'Belum ada penilaian' : decimal.format(score);
}

export function AnalyticsPanel({
    title,
    children,
}: PropsWithChildren<{ title: string }>) {
    return (
        <section
            aria-label={title}
            className="min-w-0 rounded-lg border border-slate-200 bg-surface p-4 sm:p-5"
        >
            <h2 className="mb-4 text-lg font-semibold">{title}</h2>
            {children}
        </section>
    );
}

export function ReviewMetrics({ summary }: { summary: Score }) {
    return (
        <dl className="grid gap-3 sm:grid-cols-2">
            <div className="rounded-lg border border-slate-200 bg-surface p-4">
                <dt className="text-sm font-medium text-slate-700">
                    Total evaluasi
                </dt>
                <dd className="mt-1 text-2xl font-semibold">
                    {integer.format(summary.count)}
                </dd>
            </div>
            <div className="rounded-lg border border-slate-200 bg-surface p-4">
                <dt className="text-sm font-medium text-slate-700">
                    Rata-rata nilai
                </dt>
                <dd className="mt-1 text-2xl font-semibold">
                    {scoreText(summary.score)}
                    {summary.score !== null && (
                        <span className="ml-1 text-base font-medium text-slate-600">
                            / 5
                        </span>
                    )}
                </dd>
            </div>
        </dl>
    );
}

export function AnalyticsTable({
    title,
    columns,
    rows,
}: {
    title: string;
    columns: string[];
    rows: { id: string | number; cells: ReactNode[] }[];
}) {
    return (
        <div
            role="region"
            aria-label={title}
            tabIndex={0}
            className="overflow-x-auto rounded-md border border-slate-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
            <table className="w-full text-left text-sm">
                <thead className="bg-slate-50">
                    <tr>
                        {columns.map((label) => (
                            <th className="px-3 py-2" key={label} scope="col">
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                    {rows.map(({ id, cells }) => (
                        <tr key={id}>
                            {cells.map((cell, index) => (
                                <td
                                    className="min-w-16 px-3 py-2 wrap-anywhere"
                                    key={columns[index]}
                                >
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function ChartData({ children }: PropsWithChildren) {
    return (
        <details className="mt-4">
            <summary className="w-fit cursor-pointer rounded-sm py-2 font-medium text-[#075e80] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                Data grafik
            </summary>
            <div className="mt-2">{children}</div>
        </details>
    );
}

export function ReviewTrend({
    data,
    grain,
}: {
    data: Trend[];
    grain: 'day' | 'month';
}) {
    const title = 'Tren nilai';
    const label = (bucket: string) =>
        (grain === 'day' ? day : month).format(new Date(bucket));

    return (
        <AnalyticsPanel title={title}>
            <p className="mb-2 text-sm text-slate-700">
                Rata-rata per {grain === 'day' ? 'hari' : 'bulan'} · WIB
            </p>
            <ResponsiveContainer
                width="100%"
                height={235}
                minWidth={0}
                className="overflow-clip"
            >
                <LineChart
                    data={data}
                    title={title}
                    margin={{ top: 8, right: 12, bottom: 4, left: 0 }}
                >
                    <CartesianGrid vertical={false} stroke="#cbd5e1" />
                    <XAxis
                        dataKey="bucket"
                        tickFormatter={label}
                        minTickGap={30}
                        tick={{ fontSize: 11 }}
                    />
                    <YAxis
                        domain={[1, 5]}
                        ticks={ticks}
                        width={26}
                        tick={{ fontSize: 12 }}
                    />
                    <Tooltip
                        filterNull={false}
                        labelFormatter={(value) =>
                            typeof value === 'string' ? label(value) : ''
                        }
                        formatter={(value) =>
                            scoreText(typeof value === 'number' ? value : null)
                        }
                    />
                    <Line
                        dataKey="score"
                        name="Rata-rata"
                        stroke={tone}
                        strokeWidth={2}
                        dot={{ r: 3 }}
                        isAnimationActive={false}
                    />
                </LineChart>
            </ResponsiveContainer>
            <ChartData>
                <AnalyticsTable
                    title="Data tren nilai"
                    columns={['Periode', 'Rata-rata', 'Evaluasi']}
                    rows={data.map(({ bucket, score, count }) => ({
                        id: bucket,
                        cells: [
                            label(bucket),
                            scoreText(score),
                            integer.format(count),
                        ],
                    }))}
                />
            </ChartData>
        </AnalyticsPanel>
    );
}

export function ScoreComparison({
    title,
    label,
    countLabel,
    data,
    columns = false,
}: {
    title: string;
    label: string;
    countLabel: string;
    data: ScoreGroup[];
    columns?: boolean;
}) {
    const chartHeight = columns ? 340 : Math.max(150, 36 * data.length + 33);
    const shortName = (name: string) =>
        name.length > 15 ? `${name.slice(0, 14)}…` : name;

    return (
        <AnalyticsPanel title={title}>
            <div
                role="region"
                aria-label={`Grafik ${title.toLowerCase()}`}
                tabIndex={columns || chartHeight > 400 ? 0 : undefined}
                className="max-h-[400px] overflow-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <ResponsiveContainer
                    width="100%"
                    height={chartHeight}
                    minWidth={columns ? Math.max(240, 110 * data.length) : 0}
                    className="overflow-clip"
                >
                    <BarChart
                        data={data}
                        title={title}
                        layout={columns ? 'horizontal' : 'vertical'}
                        margin={{ top: 8, right: 12, left: 0 }}
                    >
                        <CartesianGrid
                            horizontal={columns}
                            vertical={!columns}
                            stroke="#cbd5e1"
                        />
                        {columns ? (
                            <>
                                <XAxis
                                    type="category"
                                    dataKey="name"
                                    interval={0}
                                    height={38}
                                    tick={{ fontSize: 12 }}
                                    tickFormatter={shortName}
                                />
                                <YAxis
                                    type="number"
                                    domain={[0, 5]}
                                    ticks={ticks}
                                    width={32}
                                    tick={{ fontSize: 12 }}
                                />
                            </>
                        ) : (
                            <>
                                <XAxis
                                    type="number"
                                    domain={[1, 5]}
                                    ticks={ticks}
                                    tick={{ fontSize: 12 }}
                                />
                                <YAxis
                                    type="category"
                                    dataKey="name"
                                    interval={0}
                                    width={100}
                                    tick={{ fontSize: 11 }}
                                    tickFormatter={shortName}
                                />
                            </>
                        )}
                        <Tooltip
                            formatter={(value, name, item) => {
                                const count = columns
                                    ? (item.payload as ScoreGroup).count
                                    : undefined;
                                return [
                                    count === undefined
                                        ? scoreText(Number(value))
                                        : `${scoreText(Number(value))} · ${integer.format(count)} evaluasi`,
                                    name,
                                ];
                            }}
                        />
                        <Bar
                            dataKey="score"
                            name="Rata-rata"
                            fill={tone}
                            maxBarSize={columns ? 56 : 22}
                            radius={columns ? [5, 5, 0, 0] : undefined}
                            isAnimationActive={false}
                        />
                    </BarChart>
                </ResponsiveContainer>
            </div>
            <ChartData>
                <AnalyticsTable
                    title={`Data ${title.toLowerCase()}`}
                    columns={[label, 'Rata-rata', countLabel]}
                    rows={data.map(({ id, name, score, count }) => ({
                        id,
                        cells: [name, scoreText(score), integer.format(count)],
                    }))}
                />
            </ChartData>
        </AnalyticsPanel>
    );
}

export function RatingDistribution({ counts }: { counts: number[] }) {
    const title = 'Distribusi nilai';
    const data = counts.map((count, index) => ({ rating: index + 1, count }));
    return (
        <AnalyticsPanel title={title}>
            <p className="mb-2 text-sm text-slate-700">
                Jumlah jawaban untuk setiap nilai 1–5.
            </p>
            <ResponsiveContainer
                width="100%"
                height={235}
                minWidth={0}
                className="overflow-clip"
            >
                <BarChart
                    data={data}
                    title={title}
                    margin={{ top: 8, right: 12, bottom: 4, left: 0 }}
                >
                    <CartesianGrid vertical={false} stroke="#cbd5e1" />
                    <XAxis dataKey="rating" tick={{ fontSize: 12 }} />
                    <YAxis
                        allowDecimals={false}
                        width="auto"
                        tick={{ fontSize: 11 }}
                    />
                    <Tooltip
                        labelFormatter={(value) =>
                            typeof value === 'number' ? `Nilai ${value}` : value
                        }
                        formatter={(value) => integer.format(Number(value))}
                    />
                    <Bar
                        dataKey="count"
                        name="Jawaban"
                        fill={tone}
                        maxBarSize={45}
                        isAnimationActive={false}
                    />
                </BarChart>
            </ResponsiveContainer>
            <ChartData>
                <AnalyticsTable
                    title="Data distribusi nilai"
                    columns={['Nilai', 'Jawaban']}
                    rows={data.map(({ rating, count }) => ({
                        id: rating,
                        cells: [rating, integer.format(count)],
                    }))}
                />
            </ChartData>
        </AnalyticsPanel>
    );
}

export function ReviewComments({
    comments,
    title,
    children,
    chips = false,
}: PropsWithChildren<{
    comments: ReviewComment[];
    title: string;
    chips?: boolean;
}>) {
    return (
        <AnalyticsPanel title={title}>
            {comments.length > 0 ? (
                <ul className="divide-y divide-slate-200">
                    {comments.map((entry) => (
                        <li key={entry.id} className="py-3 first:pt-0">
                            <p
                                className={`mb-1 text-sm wrap-anywhere text-slate-700 ${chips ? 'flex flex-wrap items-center gap-2' : ''}`}
                            >
                                {chips ? (
                                    <>
                                        <span className="rounded-full bg-blue-50 px-2.5 py-1 font-semibold text-blue-800">
                                            {entry.trainer_name_snapshot}
                                        </span>
                                        <span className="rounded-full bg-slate-100 px-2.5 py-1 font-medium text-slate-800">
                                            {entry.training_name_snapshot}
                                        </span>
                                    </>
                                ) : (
                                    <>
                                        {entry.trainer_name_snapshot} ·{' '}
                                        {entry.training_name_snapshot} ·{' '}
                                    </>
                                )}
                                <time dateTime={entry.submitted_at}>
                                    {reviewDate.format(
                                        new Date(entry.submitted_at),
                                    )}{' '}
                                    WIB
                                </time>
                            </p>
                            <p className="wrap-anywhere whitespace-pre-wrap">
                                {entry.comment}
                            </p>
                        </li>
                    ))}
                </ul>
            ) : (
                <p>Belum ada komentar.</p>
            )}
            {children}
        </AnalyticsPanel>
    );
}
