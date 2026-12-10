import { Head } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';

export const reviewPanel =
    'rounded-lg border border-slate-200 bg-surface p-4 sm:p-6';

export function ReviewLayout({
    title,
    children,
    centered = false,
}: PropsWithChildren<{ title: string; centered?: boolean }>) {
    return (
        <div className="flex min-h-dvh flex-col bg-canvas text-ink">
            <Head title={title} />
            <header className="border-b border-slate-200 bg-surface">
                <p className="mx-auto max-w-[96rem] px-4 py-4 font-semibold text-[#075e80] sm:px-8 lg:px-10">
                    AMG
                </p>
            </header>
            <main
                className={`mx-auto w-full max-w-[96rem] flex-1 px-4 py-6 sm:px-8 sm:py-10 lg:px-10 ${centered ? 'grid place-items-center' : ''}`}
            >
                {children}
            </main>
        </div>
    );
}
