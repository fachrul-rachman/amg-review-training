import { Link, useForm } from '@inertiajs/react';
import {
    buttonClass,
    FieldError,
    inputClass,
    linkClass,
} from '@/components/admin-ui';

const fieldLabels = {
    from: 'Tanggal awal',
    to: 'Tanggal akhir',
    trainer_id: 'Trainer',
    training_id: 'Training',
};
type Filters = Record<keyof typeof fieldLabels, string>;
type Option = { id: number; name: string };

export type ReviewFilterProps = {
    filters: Partial<Filters>;
    filterErrors: Partial<Record<keyof Filters, string[]>>;
    trainers: Option[];
    trainings: Option[];
};

export function reportQuery(filters: Partial<Filters>) {
    const query = new URLSearchParams();
    for (const field of ['from', 'to', 'trainer_id', 'training_id'] as const) {
        if (filters[field]) query.set(field, filters[field]);
    }
    return query.size ? `?${query}` : '';
}

export function ReviewFilterForm({
    filters,
    filterErrors,
    trainers,
    trainings,
    path,
    trainerDetail = false,
}: ReviewFilterProps & {
    path: string;
    trainerDetail?: boolean;
}) {
    const form = useForm<Filters>({
        from: filters.from ?? '',
        to: filters.to ?? '',
        trainer_id: trainerDetail ? '' : (filters.trainer_id ?? ''),
        training_id: filters.training_id ?? '',
    });
    const selects = {
        trainer_id: trainers,
        training_id: trainings,
    };

    const fields = (Object.keys(fieldLabels) as (keyof Filters)[]).filter(
        (field) => !trainerDetail || field !== 'trainer_id',
    );

    return (
        <form
            aria-label="Filter evaluasi"
            className="mb-6 space-y-4 rounded-lg border border-slate-200 bg-surface p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) =>
                    Object.fromEntries(
                        Object.entries(data).filter(
                            ([, value]) => value !== '',
                        ),
                    ),
                );
                form.get(path, { replace: true });
            }}
        >
            <p className="text-sm text-slate-700">Tanggal kirim dalam WIB.</p>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {fields.map((field) => {
                    const error = filterErrors[field]?.[0];
                    const control = {
                        id: field,
                        name: field,
                        className: inputClass,
                        value: form.data[field],
                        'aria-invalid': error ? true : undefined,
                        'aria-describedby': error
                            ? `${field}-error`
                            : undefined,
                        onChange: (
                            event: React.ChangeEvent<
                                HTMLInputElement | HTMLSelectElement
                            >,
                        ) => form.setData(field, event.target.value),
                    };

                    return (
                        <div className="min-w-0 space-y-1" key={field}>
                            <label htmlFor={field} className="font-medium">
                                {fieldLabels[field]}
                            </label>
                            {field === 'from' || field === 'to' ? (
                                <input {...control} type="date" />
                            ) : (
                                <select {...control}>
                                    <option value="">Semua</option>
                                    {selects[field].map(({ id, name }) => (
                                        <option key={id} value={id}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                            )}
                            <FieldError id={`${field}-error`} message={error} />
                        </div>
                    );
                })}
            </div>
            <div className="flex flex-wrap items-center gap-4">
                <button
                    className={buttonClass}
                    type="submit"
                    disabled={form.processing}
                >
                    {form.processing ? 'Memuat…' : 'Terapkan filter'}
                </button>
                <Link className={linkClass} href={path}>
                    Reset filter
                </Link>
            </div>
        </form>
    );
}
