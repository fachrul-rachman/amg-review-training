import { Link } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { linkClass } from '@/components/admin-ui';
import { ReviewLayout, reviewPanel } from '@/components/review-layout';

export default function ThankYou() {
    const title = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        title.current?.focus();
    }, []);

    return (
        <ReviewLayout title="Evaluasi berhasil dikirim" centered>
            <section
                className={`${reviewPanel} w-full max-w-lg text-center sm:p-10`}
            >
                <div className="mx-auto mb-5 grid size-16 place-items-center rounded-full bg-brand/10 text-brand motion-safe:animate-[review-check_300ms_ease-out_both]">
                    <Check aria-hidden="true" size={34} strokeWidth={3} />
                </div>
                <h1
                    ref={title}
                    tabIndex={-1}
                    className="text-2xl font-semibold"
                >
                    Evaluasi berhasil dikirim
                </h1>
                <p className="mt-2 text-slate-700">
                    Terima kasih. Masukan Anda sudah tersimpan dan akan membantu
                    kami meningkatkan kualitas trainer dan training AMG.
                </p>
                <Link
                    href="/"
                    className={`${linkClass} mt-5 justify-center rounded-md border border-brand/60 px-5 py-2 hover:bg-brand/5 hover:no-underline`}
                >
                    Isi evaluasi lain
                </Link>
            </section>
        </ReviewLayout>
    );
}
