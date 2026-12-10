import { Link, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import {
    AdminLayout,
    buttonClass,
    FieldError,
    inputClass,
    linkClass,
} from '@/components/admin-ui';
import { catalogs } from '@/lib/catalog';
import type { Catalog, CatalogItem } from '@/lib/catalog';

type CatalogFormProps = {
    catalog: Catalog;
    item?: Pick<CatalogItem, 'id' | 'label'>;
};

export default function CatalogForm({ catalog, item }: CatalogFormProps) {
    const title = catalogs[catalog].title.toLowerCase();
    return (
        <AdminLayout title={`${item ? 'Ubah' : 'Tambah'} ${title}`}>
            <CatalogFieldsForm catalog={catalog} item={item} />
        </AdminLayout>
    );
}

export function CatalogFieldsForm({
    catalog,
    item,
    page = 1,
    onClose,
}: CatalogFormProps & { page?: number; onClose?: () => void }) {
    const definition = catalogs[catalog];
    const field = definition.input;
    const isQuestion = field === 'text';
    const form = useForm({
        name: isQuestion ? '' : (item?.label ?? ''),
        text: isQuestion ? (item?.label ?? '') : '',
    });
    const input = useRef<HTMLInputElement | HTMLTextAreaElement | null>(null);
    const index = `/admin/${catalog}`;
    const action = item
        ? `${index}/${item.id}${page > 1 ? `?page=${page}` : ''}`
        : index;
    const error = form.errors[field];
    const control = {
        id: field,
        name: field,
        value: form.data[field],
        required: true,
        maxLength: isQuestion ? 500 : 150,
        className: inputClass,
        'aria-invalid': Boolean(error),
        'aria-describedby': error ? 'catalog-error' : undefined,
        ref: (element: HTMLInputElement | HTMLTextAreaElement | null) => {
            input.current = element;
        },
        onChange: (
            event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
        ) => {
            form.setData(field, event.target.value);
            form.clearErrors(field);
        },
    };

    return (
        <form
            action={action}
            method="post"
            className={
                onClose
                    ? 'space-y-4'
                    : 'max-w-xl space-y-4 rounded-lg border border-slate-200 bg-surface p-4 sm:p-6'
            }
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(item ? 'patch' : 'post', action, {
                    preserveScroll: Boolean(onClose),
                    onError: () => input.current?.focus(),
                    onSuccess: onClose,
                });
            }}
        >
            <div className="space-y-1">
                <label htmlFor={field} className="font-medium">
                    {definition.field}
                </label>
                {isQuestion ? (
                    <textarea {...control} rows={4} />
                ) : (
                    <input {...control} type="text" />
                )}
                <FieldError id="catalog-error" message={error} />
            </div>
            <div className="flex flex-wrap gap-4">
                <button
                    type="submit"
                    className={buttonClass}
                    disabled={form.processing}
                >
                    {form.processing ? 'Menyimpan…' : 'Simpan'}
                </button>
                {onClose ? (
                    <button
                        type="button"
                        className={`${linkClass} cursor-pointer px-2`}
                        onClick={onClose}
                    >
                        Batal
                    </button>
                ) : (
                    <Link className={linkClass} href={index}>
                        Batal
                    </Link>
                )}
            </div>
        </form>
    );
}
