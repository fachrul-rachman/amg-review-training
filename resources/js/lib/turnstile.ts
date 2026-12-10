type TurnstileOptions = {
    sitekey: string;
    action: string;
    execution: 'render';
    appearance: 'always';
    size: 'normal' | 'compact';
    theme: 'light';
    retry: 'never';
    'refresh-expired': 'auto';
    'refresh-timeout': 'never';
    'response-field': false;
    callback: (token: string) => void;
    'error-callback': () => boolean;
    'expired-callback': () => void;
    'timeout-callback': () => void;
};

export type Turnstile = {
    render: (
        container: HTMLElement,
        options: TurnstileOptions,
    ) => string | null;
    remove: (widget: string) => void;
};

let loading: Promise<Turnstile> | undefined;

export function loadTurnstile(): Promise<Turnstile> {
    if (loading) {
        return loading;
    }

    loading = new Promise<Turnstile>((resolve, reject) => {
        const script = document.createElement('script');
        script.src =
            'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        const timeout = window.setTimeout(fail, 10000);

        function fail() {
            window.clearTimeout(timeout);
            script.remove();
            reject(new Error('Turnstile is unavailable'));
        }

        script.addEventListener('error', fail, { once: true });
        script.addEventListener(
            'load',
            () => {
                const api = (window as Window & { turnstile?: Turnstile })
                    .turnstile;
                if (!api) {
                    fail();
                    return;
                }
                // The script load event is the readiness signal for this async script.
                window.clearTimeout(timeout);
                resolve(api);
            },
            { once: true },
        );
        document.head.append(script);
    }).catch((error: unknown) => {
        loading = undefined;
        throw error;
    });

    return loading;
}
