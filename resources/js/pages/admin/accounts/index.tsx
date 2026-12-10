import { Link, useForm, usePage } from '@inertiajs/react';
import { CircleCheck, Power } from 'lucide-react';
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
import type { Account } from '@/types/auth';
import { AccountFieldsForm } from './form';

type Accounts = Pagination & {
    data: Account[];
};

function AccountRow({
    account,
    ownAccount,
    page,
    onEdit,
}: {
    account: Account;
    ownAccount: boolean;
    page: number;
    onEdit: () => void;
}) {
    const form = useForm({ is_active: !account.is_active });
    const path = `/admin/accounts/${account.id}`;
    const StatusIcon = account.is_active ? Power : CircleCheck;

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-3">
            <div className="min-w-0">
                <h2 className="font-semibold wrap-break-word">
                    {account.name}
                </h2>
                <p className="text-sm text-slate-700">{account.phone}</p>
                <p className="text-sm text-slate-700">
                    {account.is_active ? 'Aktif' : 'Nonaktif'}
                    {ownAccount && ' · Akun Anda'}
                </p>
                <FieldError message={form.errors.is_active} />
            </div>
            <div className="flex flex-wrap items-center gap-1">
                <button
                    type="button"
                    className={`${linkClass} cursor-pointer px-2`}
                    aria-haspopup="dialog"
                    aria-label={`Ubah ${account.name}`}
                    onClick={(event) => {
                        event.currentTarget.focus();
                        onEdit();
                    }}
                >
                    Ubah
                </button>
                {!ownAccount && (
                    <AdminIconButton
                        label={`${account.is_active ? 'Nonaktifkan' : 'Aktifkan'} ${account.name}`}
                        tone={account.is_active ? 'danger' : 'positive'}
                        disabled={form.processing}
                        onClick={() => {
                            if (
                                account.is_active &&
                                !window.confirm(
                                    `Nonaktifkan akun ${account.name} dan akhiri sesinya?`,
                                )
                            ) {
                                return;
                            }
                            form.transform(() => ({
                                is_active: !account.is_active,
                            }));
                            form.patch(`${path}/status?page=${page}`, {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <StatusIcon size={19} aria-hidden="true" />
                    </AdminIconButton>
                )}
            </div>
        </li>
    );
}

export default function Index({ accounts }: { accounts: Accounts }) {
    const { auth } = usePage().props;
    const [editing, setEditing] = useState<Account | null>(null);

    return (
        <AdminLayout title="Account">
            <Link
                className={`${buttonClass} mb-4`}
                href="/admin/accounts/create"
            >
                Tambah akun
            </Link>
            <ul className="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-surface">
                {accounts.data.map((account) => (
                    <AccountRow
                        key={account.id}
                        account={account}
                        ownAccount={account.id === auth.user?.id}
                        page={accounts.current_page}
                        onEdit={() => setEditing(account)}
                    />
                ))}
            </ul>
            <AdminPagination page={accounts} label="Halaman akun" />
            {editing && (
                <AdminEditDialog
                    title="Ubah akun"
                    onDismiss={() => setEditing(null)}
                >
                    {(close) => (
                        <AccountFieldsForm
                            mode="edit"
                            account={editing}
                            page={accounts.current_page}
                            onClose={close}
                        />
                    )}
                </AdminEditDialog>
            )}
        </AdminLayout>
    );
}
