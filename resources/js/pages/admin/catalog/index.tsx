import { Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CircleCheck, Power } from 'lucide-react';
import { useState } from 'react';
import {
    AdminEditDialog,
    AdminIconButton,
    AdminLayout,
    AdminPagination,
    buttonClass,
    FieldError,
    linkClass,
} from '@/components/admin-ui';
import type { Pagination } from '@/components/admin-ui';
import { catalogs } from '@/lib/catalog';
import type { Catalog, CatalogItem } from '@/lib/catalog';
import { CatalogFieldsForm } from './form';

type CatalogPage = Pagination & {
    data: CatalogItem[];
    from: number | null;
    total: number;
};

type CatalogChange = { is_active: boolean } | { direction: 'up' | 'down' };

function CatalogRow({
    item,
    catalog,
    position,
    page,
    onEdit,
}: {
    item: CatalogItem;
    catalog: Catalog;
    position: number;
    page: CatalogPage;
    onEdit: () => void;
}) {
    const path = `/admin/${catalog}/${item.id}`;
    const StatusIcon = item.is_active ? Power : CircleCheck;
    const form = useForm<{ is_active?: boolean; direction?: 'up' | 'down' }>(
        {},
    );

    function change(action: 'status' | 'order', data: CatalogChange) {
        form.transform(() => data);
        form.patch(`${path}/${action}?page=${page.current_page}`, {
            preserveScroll: true,
        });
    }

    return (
        <li className="flex flex-wrap items-start justify-between gap-x-6 gap-y-1 px-4 py-3">
            <div className="min-w-0">
                <h2 className="font-semibold wrap-anywhere whitespace-pre-line">
                    {catalog === 'questions' && `${position}. `}
                    {item.label}
                </h2>
                <p className="text-sm text-slate-700">
                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                </p>
                <FieldError
                    message={form.errors.is_active ?? form.errors.direction}
                />
            </div>
            <div className="flex flex-wrap items-center gap-1">
                <button
                    type="button"
                    className={`${linkClass} cursor-pointer px-2`}
                    aria-haspopup="dialog"
                    aria-label={`Ubah ${item.label}`}
                    onClick={(event) => {
                        event.currentTarget.focus();
                        onEdit();
                    }}
                >
                    Ubah
                </button>
                <AdminIconButton
                    label={`${item.is_active ? 'Nonaktifkan' : 'Aktifkan'} ${item.label}`}
                    tone={item.is_active ? 'danger' : 'positive'}
                    disabled={form.processing}
                    onClick={() => {
                        if (
                            !item.is_active ||
                            window.confirm(
                                `Nonaktifkan ${catalogs[catalog].title.toLowerCase()} ini?`,
                            )
                        ) {
                            change('status', { is_active: !item.is_active });
                        }
                    }}
                >
                    <StatusIcon size={19} aria-hidden="true" />
                </AdminIconButton>
                {catalog === 'questions' && (
                    <>
                        <AdminIconButton
                            disabled={form.processing || position === 1}
                            label={`Naikkan pertanyaan ${position}`}
                            onClick={() => change('order', { direction: 'up' })}
                        >
                            <ArrowUp size={19} aria-hidden="true" />
                        </AdminIconButton>
                        <AdminIconButton
                            disabled={
                                form.processing || position === page.total
                            }
                            label={`Turunkan pertanyaan ${position}`}
                            onClick={() =>
                                change('order', { direction: 'down' })
                            }
                        >
                            <ArrowDown size={19} aria-hidden="true" />
                        </AdminIconButton>
                    </>
                )}
            </div>
        </li>
    );
}

export default function Index({
    catalog,
    items,
}: {
    catalog: Catalog;
    items: CatalogPage;
}) {
    const { title } = catalogs[catalog];
    const [editing, setEditing] = useState<CatalogItem | null>(null);

    return (
        <AdminLayout title={title}>
            <Link
                className={`${buttonClass} mb-4`}
                href={`/admin/${catalog}/create`}
            >
                Tambah {title.toLowerCase()}
            </Link>
            {items.data.length > 0 ? (
                <ul className="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-surface">
                    {items.data.map((item, index) => (
                        <CatalogRow
                            key={item.id}
                            item={item}
                            catalog={catalog}
                            position={(items.from ?? 1) + index}
                            page={items}
                            onEdit={() => setEditing(item)}
                        />
                    ))}
                </ul>
            ) : (
                <p className="rounded-lg border border-slate-200 bg-surface p-4">
                    Belum ada {title.toLowerCase()} di halaman ini.
                </p>
            )}
            <AdminPagination
                page={items}
                label={`Halaman ${title.toLowerCase()}`}
            />
            {editing && (
                <AdminEditDialog
                    title={`Ubah ${title.toLowerCase()}`}
                    onDismiss={() => setEditing(null)}
                >
                    {(close) => (
                        <CatalogFieldsForm
                            catalog={catalog}
                            item={editing}
                            page={items.current_page}
                            onClose={close}
                        />
                    )}
                </AdminEditDialog>
            )}
        </AdminLayout>
    );
}
