import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    ChevronsLeft,
    ChevronsRight,
    ClipboardList,
    GraduationCap,
    LayoutDashboard,
    ListChecks,
    LogOut,
    Menu,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ComponentProps, PropsWithChildren, ReactNode } from 'react';

export const inputClass =
    'min-h-11 w-full rounded-md border border-slate-400 bg-surface px-3 py-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
export const buttonClass =
    'inline-flex min-h-11 items-center justify-center rounded-md bg-[#07678b] px-4 py-2 font-semibold text-white hover:bg-[#065673] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60';
export const linkClass =
    'inline-flex min-h-11 items-center rounded-sm font-medium text-[#075e80] underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

const adminLinks = [
    ['/admin/dashboard', 'Dashboard', LayoutDashboard],
    ['/admin/trainers', 'Trainer', GraduationCap],
    ['/admin/trainings', 'Training', BookOpen],
    ['/admin/questions', 'Pertanyaan', ListChecks],
    ['/admin/reviews', 'Evaluasi', ClipboardList],
    ['/admin/accounts', 'Account', ShieldCheck],
] as const;

const sidebarPreference = 'amg-admin-sidebar-collapsed';

export function AdminBrandMark({ className = '' }: { className?: string }) {
    return (
        <span
            aria-hidden="true"
            className={`grid shrink-0 place-items-center rounded-xl bg-linear-to-br from-[#087ba8] to-[#075477] font-extrabold tracking-tight text-white ${className}`}
        >
            AMG
        </span>
    );
}

export type Pagination = {
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export function AdminPagination({
    page,
    label,
}: {
    page: Pagination;
    label: string;
}) {
    return page.last_page > 1 ? (
        <nav
            aria-label={label}
            className="mt-3 flex flex-wrap items-center gap-4"
        >
            {page.prev_page_url && (
                <Link className={linkClass} href={page.prev_page_url}>
                    Sebelumnya
                </Link>
            )}
            <span>
                Halaman {page.current_page} dari {page.last_page}
            </span>
            {page.next_page_url && (
                <Link className={linkClass} href={page.next_page_url}>
                    Berikutnya
                </Link>
            )}
        </nav>
    ) : null;
}

export function FieldError({ id, message }: { id?: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm text-red-800">
            {message}
        </p>
    ) : null;
}

export function AdminIconButton({
    label,
    tone = 'neutral',
    children,
    className = '',
    ...button
}: ComponentProps<'button'> & {
    label: string;
    tone?: 'neutral' | 'danger' | 'positive';
}) {
    const tones = {
        neutral: 'text-review-blue hover:bg-blue-50',
        danger: 'text-red-700 hover:bg-red-50',
        positive: 'text-emerald-700 hover:bg-emerald-50',
    };

    return (
        <button
            {...button}
            type="button"
            aria-label={label}
            title={label}
            className={`inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-default disabled:opacity-50 ${tones[tone]} ${className}`}
        >
            {children}
        </button>
    );
}

export function AdminEditDialog({
    title,
    onDismiss,
    children,
}: {
    title: string;
    onDismiss: () => void;
    children: (close: () => void) => ReactNode;
}) {
    const dialog = useRef<HTMLDialogElement>(null);
    const headingId = useId();

    useEffect(() => {
        const element = dialog.current;
        if (element && !element.open) element.showModal();
    }, []);

    return (
        <dialog
            ref={dialog}
            aria-labelledby={headingId}
            className="admin-edit-dialog m-auto max-h-[calc(100dvh-2rem)] w-[min(32rem,calc(100vw-2rem))] overflow-y-auto rounded-2xl border border-slate-200 bg-surface p-5 text-ink shadow-xl sm:p-6"
            onClose={onDismiss}
        >
            <h1
                id={headingId}
                className="mb-5 text-xl font-bold tracking-tight"
            >
                {title}
            </h1>
            {children(() => dialog.current?.close())}
        </dialog>
    );
}

export function AdminLayout({
    title,
    action,
    children,
}: PropsWithChildren<{ title: string; action?: ReactNode }>) {
    const {
        props: { status, auth },
        url,
    } = usePage();
    const [menuOpen, setMenuOpen] = useState(false);
    const [collapsed, setCollapsed] = useState(() => {
        try {
            return window.sessionStorage.getItem(sidebarPreference) === 'true';
        } catch {
            return false;
        }
    });
    const SidebarIcon = collapsed ? ChevronsRight : ChevronsLeft;
    const sidebarAction = collapsed ? 'Lebarkan menu' : 'Ciutkan menu';
    const pathname = url.split('?')[0];
    const adminName = auth.user?.name ?? 'Admin';
    const initials = adminName
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => Array.from(part)[0])
        .join('')
        .toLocaleUpperCase('id-ID');
    const navLink = `flex min-h-11 items-center justify-start gap-3 rounded-lg px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand ${collapsed ? 'lg:justify-center lg:px-0' : ''}`;
    const labels = collapsed ? 'lg:sr-only' : '';

    function toggleSidebar() {
        const next = !collapsed;
        setCollapsed(next);
        try {
            window.sessionStorage.setItem(sidebarPreference, String(next));
        } catch {
            // The current page still keeps the sidebar state if storage is blocked.
        }
    }

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title={title} />
            <header className="border-b border-slate-200 bg-surface lg:hidden">
                <div className="flex min-h-16 items-center justify-between gap-2 px-4 sm:px-6">
                    <Link
                        className="flex min-h-11 items-center gap-2 rounded-md text-sm font-bold focus-visible:outline-2 focus-visible:outline-brand"
                        href="/admin/dashboard"
                        onClick={() => setMenuOpen(false)}
                    >
                        <AdminBrandMark className="size-9 text-[11px]" />
                        <span>AMG Training Review</span>
                    </Link>
                    <button
                        type="button"
                        className={`${linkClass} shrink-0 cursor-pointer gap-2 px-2 text-sm`}
                        aria-controls="admin-sidebar"
                        aria-expanded={menuOpen}
                        onClick={() => setMenuOpen(!menuOpen)}
                    >
                        <Menu size={19} aria-hidden="true" />
                        Menu
                    </button>
                </div>
            </header>
            <div
                className={`lg:grid lg:min-h-dvh ${collapsed ? 'lg:grid-cols-[4.5rem_minmax(0,1fr)]' : 'lg:grid-cols-[15rem_minmax(0,1fr)]'}`}
            >
                <aside
                    id="admin-sidebar"
                    className={`${menuOpen ? 'flex' : 'hidden'} min-w-0 flex-col border-b border-slate-200 bg-surface lg:sticky lg:top-0 lg:flex lg:h-dvh lg:border-r lg:border-b-0`}
                >
                    <div className="hidden shrink-0 px-3 py-4 lg:block">
                        <Link
                            className={`flex min-h-11 items-center gap-3 rounded-lg text-sm font-bold focus-visible:outline-2 focus-visible:outline-brand ${collapsed ? 'justify-center' : 'px-1'}`}
                            href="/admin/dashboard"
                            title={
                                collapsed ? 'AMG Training Review' : undefined
                            }
                        >
                            <AdminBrandMark className="size-10 text-xs" />
                            <span className={labels}>AMG Training Review</span>
                        </Link>
                    </div>
                    <nav
                        id="admin-navigation"
                        aria-label="Navigasi admin"
                        className="min-h-0 px-2 py-2 lg:flex-1 lg:overflow-y-auto"
                    >
                        <ul className="space-y-1 px-1">
                            {adminLinks.map(([href, label, Icon]) => {
                                const current =
                                    pathname === href
                                        ? 'page'
                                        : pathname.startsWith(`${href}/`)
                                          ? 'location'
                                          : undefined;
                                return (
                                    <li key={href}>
                                        <Link
                                            className={`${navLink} ${current ? 'relative bg-blue-100 font-semibold text-blue-900 before:absolute before:inset-y-2.5 before:left-0 before:w-0.5 before:rounded-full before:bg-blue-700' : 'text-slate-700 hover:bg-slate-50'}`}
                                            href={href}
                                            title={
                                                collapsed ? label : undefined
                                            }
                                            aria-current={current}
                                            onClick={() => setMenuOpen(false)}
                                        >
                                            <Icon
                                                size={19}
                                                className="shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span className={labels}>
                                                {label}
                                            </span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                    <div className="mt-auto shrink-0 border-t border-slate-200 p-2 sm:p-3">
                        <button
                            type="button"
                            className={`${navLink} w-full cursor-pointer text-slate-700 hover:bg-slate-50 max-lg:hidden`}
                            aria-controls="admin-navigation"
                            aria-expanded={!collapsed}
                            title={sidebarAction}
                            onClick={toggleSidebar}
                        >
                            <SidebarIcon
                                size={19}
                                className="shrink-0"
                                aria-hidden="true"
                            />
                            <span className={labels}>{sidebarAction}</span>
                        </button>
                        <div
                            className={`flex items-center gap-2 px-1 ${collapsed ? 'lg:flex-col lg:px-0' : ''}`}
                        >
                            <div
                                className="flex min-w-0 flex-1 items-center gap-2"
                                title={adminName}
                            >
                                <span
                                    aria-hidden="true"
                                    className="grid size-9 shrink-0 place-items-center rounded-full bg-blue-100 text-xs font-bold text-blue-900"
                                >
                                    {initials}
                                </span>
                                <span
                                    className={`truncate text-sm font-semibold ${labels}`}
                                >
                                    {adminName}
                                </span>
                            </div>
                            <Link
                                className="inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                method="post"
                                href="/logout"
                                aria-label="Keluar"
                                title="Keluar"
                            >
                                <LogOut size={19} aria-hidden="true" />
                            </Link>
                        </div>
                    </div>
                </aside>
                <main className="min-w-0 px-4 py-6 sm:px-6 xl:px-8">
                    <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            {title}
                        </h1>
                        {action}
                    </div>
                    {status && (
                        <p
                            role="status"
                            className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-emerald-900"
                        >
                            {status}
                        </p>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}
