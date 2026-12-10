import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, EyeOff, LockKeyhole, Phone } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    AdminBrandMark,
    AdminIconButton,
    buttonClass,
    FieldError,
    inputClass,
} from '@/components/admin-ui';

export default function Login() {
    const form = useForm({ phone: '', password: '' });
    const phone = useRef<HTMLInputElement>(null);
    const [visible, setVisible] = useState(false);
    const VisibilityIcon = visible ? EyeOff : Eye;
    const credentialClass = `${inputClass} min-h-12 rounded-xl border-slate-300 pl-11 text-sm`;
    const fieldIcon =
        'pointer-events-none absolute inset-y-0 left-3.5 my-auto text-slate-500';

    return (
        <main className="grid min-h-dvh place-items-center bg-canvas bg-[radial-gradient(ellipse_at_top,#dceffb_0%,transparent_68%)] px-4 py-8 text-ink sm:py-12">
            <Head title="Masuk admin" />
            <div className="relative w-full max-w-md overflow-hidden rounded-3xl border border-slate-200 bg-surface p-6 shadow-[0_20px_70px_-28px_#075e8059] sm:p-9">
                <div
                    aria-hidden="true"
                    className="absolute inset-x-0 top-0 h-1 bg-linear-to-r from-review-blue via-brand to-sky-400"
                />
                <div className="mb-7">
                    <div className="mb-5 flex items-center gap-3">
                        <AdminBrandMark className="size-12 text-sm" />
                        <p className="text-sm font-semibold text-review-blue">
                            AMG Training Review
                        </p>
                    </div>
                    <h1 className="font-review-display text-3xl leading-tight font-bold tracking-tight sm:text-4xl">
                        Masuk admin
                    </h1>
                </div>
                <form
                    className="space-y-5"
                    action="/login"
                    method="post"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/login', {
                            onError: () => phone.current?.focus(),
                            onFinish: () => {
                                form.reset('password');
                                setVisible(false);
                            },
                        });
                    }}
                >
                    <div className="space-y-1.5">
                        <label
                            htmlFor="phone"
                            className="text-sm font-semibold"
                        >
                            Nomor telepon
                        </label>
                        <div className="relative">
                            <Phone
                                size={18}
                                className={fieldIcon}
                                aria-hidden="true"
                            />
                            <input
                                ref={phone}
                                id="phone"
                                name="phone"
                                type="tel"
                                autoComplete="username"
                                autoCapitalize="none"
                                spellCheck={false}
                                maxLength={50}
                                required
                                aria-invalid={Boolean(form.errors.phone)}
                                aria-describedby={
                                    form.errors.phone
                                        ? 'phone-error'
                                        : undefined
                                }
                                className={`${credentialClass} aria-invalid:border-red-600`}
                                value={form.data.phone}
                                onChange={(event) => {
                                    form.setData('phone', event.target.value);
                                    form.clearErrors('phone');
                                }}
                            />
                        </div>
                        <FieldError
                            id="phone-error"
                            message={form.errors.phone}
                        />
                    </div>
                    <div className="space-y-1.5">
                        <label
                            htmlFor="password"
                            className="text-sm font-semibold"
                        >
                            Kata sandi
                        </label>
                        <div className="relative">
                            <LockKeyhole
                                size={18}
                                className={fieldIcon}
                                aria-hidden="true"
                            />
                            <input
                                id="password"
                                name="password"
                                type={visible ? 'text' : 'password'}
                                autoComplete="current-password"
                                maxLength={128}
                                required
                                className={`${credentialClass} pr-14`}
                                value={form.data.password}
                                onChange={(event) =>
                                    form.setData('password', event.target.value)
                                }
                            />
                            <AdminIconButton
                                label={
                                    visible
                                        ? 'Sembunyikan kata sandi'
                                        : 'Tampilkan kata sandi'
                                }
                                aria-controls="password"
                                className="absolute inset-y-0 right-0.5 my-auto"
                                onClick={() => setVisible(!visible)}
                            >
                                <VisibilityIcon size={19} aria-hidden="true" />
                            </AdminIconButton>
                        </div>
                    </div>
                    <button
                        type="submit"
                        className={`${buttonClass} mt-1 min-h-12 w-full cursor-pointer gap-2 rounded-xl disabled:cursor-wait`}
                        disabled={form.processing}
                    >
                        {form.processing ? 'Sedang masuk…' : 'Masuk'}
                        <ArrowRight size={18} aria-hidden="true" />
                    </button>
                </form>
            </div>
        </main>
    );
}
