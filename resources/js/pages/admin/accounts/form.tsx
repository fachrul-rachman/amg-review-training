import { Link, useForm, usePage } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import {
    AdminIconButton,
    AdminLayout,
    buttonClass,
    FieldError,
    inputClass,
    linkClass,
} from '@/components/admin-ui';
import type { Account } from '@/types/auth';

type AccountFormProps =
    | { mode: 'create'; account?: undefined }
    | { mode: 'edit'; account: Pick<Account, 'id' | 'name' | 'phone'> };

function AccountField({
    name,
    label,
    error,
    type = 'text',
    ...input
}: ComponentProps<'input'> & {
    name: string;
    label: string;
    error?: string;
}) {
    const id = useId();
    const [visible, setVisible] = useState(false);
    const isPassword = type === 'password';
    const VisibilityIcon = visible ? EyeOff : Eye;

    return (
        <div className="space-y-1">
            <label htmlFor={id} className="font-medium">
                {label}
            </label>
            <div className="relative">
                <input
                    {...input}
                    id={id}
                    name={name}
                    type={isPassword && visible ? 'text' : type}
                    className={`${inputClass} ${isPassword ? 'pr-12' : ''}`}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? `${id}-error` : undefined}
                />
                {isPassword && (
                    <AdminIconButton
                        className="absolute inset-y-0 right-0"
                        label={`${visible ? 'Sembunyikan' : 'Tampilkan'} ${label.toLowerCase()}`}
                        aria-controls={id}
                        onClick={() => setVisible(!visible)}
                    >
                        <VisibilityIcon size={19} aria-hidden="true" />
                    </AdminIconButton>
                )}
            </div>
            <FieldError id={`${id}-error`} message={error} />
        </div>
    );
}

export default function AccountForm(props: AccountFormProps) {
    return (
        <AdminLayout
            title={props.mode === 'edit' ? 'Ubah akun' : 'Tambah akun'}
        >
            <AccountFieldsForm {...props} />
        </AdminLayout>
    );
}

export function AccountFieldsForm({
    mode,
    account,
    page = 1,
    onClose,
}: AccountFormProps & { page?: number; onClose?: () => void }) {
    const { auth } = usePage().props;
    const formElement = useRef<HTMLFormElement>(null);
    const form = useForm({
        name: account?.name ?? '',
        phone: account?.phone ?? '',
        password: '',
        password_confirmation: '',
    });
    const allowPassword = mode === 'create' || account.id !== auth.user?.id;
    const showConfirmation = mode === 'create' || form.data.password !== '';

    return (
        <form
            ref={formElement}
            className={
                onClose
                    ? 'space-y-4'
                    : 'max-w-lg space-y-4 rounded-lg border border-slate-200 bg-surface p-4 sm:p-6'
            }
            onSubmit={(event) => {
                event.preventDefault();
                const options = {
                    preserveScroll: Boolean(onClose),
                    onSuccess: onClose,
                    onError: () => {
                        requestAnimationFrame(() => {
                            formElement.current
                                ?.querySelector<HTMLInputElement>(
                                    '[aria-invalid="true"]',
                                )
                                ?.focus();
                        });
                    },
                };
                if (mode === 'create') {
                    form.post('/admin/accounts', options);
                } else {
                    form.patch(
                        `/admin/accounts/${account.id}${page > 1 ? `?page=${page}` : ''}`,
                        options,
                    );
                }
            }}
        >
            <AccountField
                name="name"
                label="Nama admin"
                autoComplete="off"
                required
                maxLength={150}
                value={form.data.name}
                error={form.errors.name}
                onChange={(event) => form.setData('name', event.target.value)}
            />
            <AccountField
                name="phone"
                label="Nomor telepon"
                type="tel"
                autoComplete="off"
                required
                maxLength={50}
                value={form.data.phone}
                error={form.errors.phone}
                onChange={(event) => form.setData('phone', event.target.value)}
            />
            {allowPassword && (
                <>
                    <AccountField
                        name="password"
                        label="Kata sandi baru"
                        type="password"
                        autoComplete="new-password"
                        required={mode === 'create'}
                        minLength={12}
                        maxLength={128}
                        value={form.data.password}
                        error={form.errors.password}
                        onChange={(event) => {
                            const password = event.target.value;
                            form.setData((data) => ({
                                ...data,
                                password,
                                password_confirmation: password
                                    ? data.password_confirmation
                                    : '',
                            }));
                            form.clearErrors('password');
                        }}
                    />
                    <p className="text-sm text-slate-700">
                        {mode === 'edit' && !showConfirmation
                            ? 'Kosongkan jika kata sandi tetap sama.'
                            : 'Gunakan kata sandi minimal 12 karakter.'}
                    </p>
                    {showConfirmation && (
                        <AccountField
                            name="password_confirmation"
                            label="Konfirmasi kata sandi"
                            type="password"
                            autoComplete="new-password"
                            required
                            maxLength={128}
                            value={form.data.password_confirmation}
                            onChange={(event) => {
                                form.setData(
                                    'password_confirmation',
                                    event.target.value,
                                );
                                form.clearErrors('password');
                            }}
                        />
                    )}
                    {mode === 'edit' && showConfirmation && (
                        <p className="text-sm text-slate-700">
                            Sesi akun ini akan diakhiri setelah kata sandi baru
                            disimpan.
                        </p>
                    )}
                </>
            )}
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
                    <Link className={linkClass} href="/admin/accounts">
                        Batal
                    </Link>
                )}
            </div>
        </form>
    );
}
