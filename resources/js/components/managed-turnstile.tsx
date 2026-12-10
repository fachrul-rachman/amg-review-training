import { useEffect, useRef, useState } from 'react';
import { linkClass } from '@/components/admin-ui';
import { loadTurnstile } from '@/lib/turnstile';
import type { Turnstile } from '@/lib/turnstile';

export default function ManagedTurnstile({
    siteKey,
    action,
    onToken,
}: {
    siteKey: string;
    action: string;
    onToken: (token: string | null) => void;
}) {
    const container = useRef<HTMLDivElement>(null);
    const [attempt, setAttempt] = useState(0);
    const [size, setSize] = useState<'normal' | 'compact'>();
    const [status, setStatus] = useState<'pending' | 'verified' | 'failed'>(
        'pending',
    );

    useEffect(() => {
        const target = container.current;
        if (!target) return;

        let previousSize: 'normal' | 'compact' | undefined;
        const observer = new ResizeObserver(([entry]) => {
            if (!entry || entry.contentRect.width === 0) return;
            const next = entry.contentRect.width >= 300 ? 'normal' : 'compact';
            if (next !== previousSize) {
                previousSize = next;
                onToken(null);
                setSize(next);
            }
        });
        observer.observe(target);

        return () => observer.disconnect();
    }, [onToken]);

    useEffect(() => {
        const target = container.current;
        if (!target || !size) return;
        let current = true;
        let api: Turnstile | undefined;
        let widget: string | null = null;

        function update(
            token: string | null,
            status: 'pending' | 'verified' | 'failed',
        ) {
            if (current) {
                onToken(token);
                setStatus(status);
            }
        }

        void loadTurnstile()
            .then((turnstile) => {
                if (!current) {
                    return;
                }
                update(null, 'pending');
                api = turnstile;
                widget = turnstile.render(target, {
                    sitekey: siteKey,
                    action,
                    execution: 'render',
                    appearance: 'always',
                    size,
                    theme: 'light',
                    retry: 'never',
                    'refresh-expired': 'auto',
                    'refresh-timeout': 'never',
                    'response-field': false,
                    callback: (token) => update(token, 'verified'),
                    'error-callback': () => {
                        update(null, 'failed');
                        return true;
                    },
                    'expired-callback': () => update(null, 'pending'),
                    'timeout-callback': () => update(null, 'failed'),
                });
                if (!widget) {
                    update(null, 'failed');
                }
            })
            .catch(() => update(null, 'failed'));

        return () => {
            current = false;
            if (api && widget) {
                api.remove(widget);
            }
        };
    }, [action, attempt, onToken, siteKey, size]);

    return (
        <div className="min-w-0 space-y-2">
            <h2 className="text-lg font-semibold">Verifikasi keamanan</h2>
            <div ref={container} />
            <p
                role="status"
                className={
                    status === 'failed' ? 'text-sm text-red-800' : 'sr-only'
                }
            >
                {status === 'verified'
                    ? 'Verifikasi selesai.'
                    : status === 'failed'
                      ? 'Verifikasi belum berhasil. Jawaban Anda masih ada.'
                      : ''}
            </p>
            {status === 'failed' && (
                <button
                    type="button"
                    className={linkClass}
                    onClick={() => {
                        setStatus('pending');
                        setAttempt((value) => value + 1);
                    }}
                >
                    Coba verifikasi lagi
                </button>
            )}
        </div>
    );
}
