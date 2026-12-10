import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { buttonClass, inputClass } from '@/components/admin-ui';
import ManagedTurnstile from '@/components/managed-turnstile';
import { ReviewLayout, reviewPanel } from '@/components/review-layout';
import StarRating from '@/components/star-rating';

const dateRangeMessage =
    'Pilih tanggal training dalam 7 hari terakhir, termasuk hari ini (WIB).';

type Option = { id: number; name: string; revision: string };
type Question = { id: number; version_id: number; text: string };
type ReviewFormData = {
    trainers: Option[];
    trainings: Option[];
    questions: Question[];
    revision: string;
    nonce: string;
    training_dates: { min: string; max: string };
    turnstile: { site_key: string; action: string };
};

function CatalogSelect({
    id,
    label,
    selected,
    options,
    onChange,
}: {
    id: string;
    label: string;
    selected?: Option;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <div className="min-w-0 space-y-1">
            <label htmlFor={id} className="font-medium">
                {label}
            </label>
            <select
                id={id}
                name={id}
                value={selected?.id ?? ''}
                onChange={(event) => onChange(event.target.value)}
                required
                className={inputClass}
            >
                <option value="">Pilih {label.toLowerCase()}</option>
                {options.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.name}
                    </option>
                ))}
            </select>
        </div>
    );
}

function ReviewForm({ form }: { form: ReviewFormData }) {
    const [trainerId, setTrainerId] = useState('');
    const [trainingId, setTrainingId] = useState('');
    const [chosenDate, setChosenDate] = useState<string | null>(null);
    const [dateError, setDateError] = useState('');
    const [ratings, setRatings] = useState<Partial<Record<number, number>>>({});
    const [comment, setComment] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [token, setToken] = useState<string | null>(null);
    const [verificationAttempt, setVerificationAttempt] = useState(0);
    const submitting = useRef(false);
    const pendingNonce = useRef<string | null>(null);
    const feedback = useRef<HTMLParagraphElement>(null);
    const dateInput = useRef<HTMLInputElement>(null);
    const trainer = form.trainers.find(({ id }) => String(id) === trainerId);
    const training = form.trainings.find(({ id }) => String(id) === trainingId);
    const trainingDate = chosenDate ?? form.training_dates.max;
    const dateValid =
        trainingDate >= form.training_dates.min &&
        trainingDate <= form.training_dates.max;
    const dateMessage =
        dateError || (trainingDate && !dateValid ? dateRangeMessage : '');
    const complete =
        form.questions.every(
            (question) => ratings[question.version_id] !== undefined,
        ) &&
        trainer !== undefined &&
        training !== undefined &&
        dateValid;

    useEffect(() => {
        if (error) {
            feedback.current?.focus();
        }
        if (dateError) {
            dateInput.current?.focus();
        }
    }, [dateError, error]);

    function finish() {
        submitting.current = false;
        setBusy(false);
        setToken(null);
        setVerificationAttempt((value) => value + 1);
    }

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            submitting.current ||
            !complete ||
            !trainer ||
            !training ||
            !token
        ) {
            return;
        }
        const answers = form.questions.map((question) => ({
            question_id: question.id,
            rating: ratings[question.version_id],
        }));

        submitting.current = true;
        setBusy(true);
        setError('');

        const nonce = pendingNonce.current ?? form.nonce;
        pendingNonce.current = nonce;
        router.post(
            '/reviews',
            {
                nonce,
                revision: form.revision,
                trainer_id: trainer.id,
                trainer_revision: trainer.revision,
                training_id: training.id,
                training_revision: training.revision,
                training_date: trainingDate,
                answers,
                comment,
                turnstile_token: token,
            },
            {
                onError: (errors) => {
                    if (errors.nonce) {
                        pendingNonce.current = null;
                    }
                    if (errors.training_date) {
                        setDateError(errors.training_date);
                        return;
                    }
                    setError(
                        Object.values(errors)[0] ||
                            'Periksa jawaban Anda, lalu coba lagi.',
                    );
                },
                onNetworkError: () => {
                    setError(
                        'Koneksi terputus. Jawaban Anda masih ada. Silakan coba kirim lagi.',
                    );
                    return false;
                },
                onHttpException: (response) => {
                    setError(
                        response.status === 419
                            ? 'Sesi formulir berakhir. Muat ulang halaman untuk memulai sesi baru.'
                            : 'Evaluasi belum dapat dikonfirmasi. Silakan coba kirim lagi.',
                    );
                    return false;
                },
                onFinish: finish,
            },
        );
    }

    return (
        <form
            action="/reviews"
            method="post"
            onSubmit={submit}
            className="mx-auto mt-7 w-full max-w-6xl sm:mt-10"
        >
            {error && (
                <p
                    ref={feedback}
                    role="alert"
                    tabIndex={-1}
                    className="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-red-900"
                >
                    {error}
                </p>
            )}
            <fieldset
                disabled={busy}
                className="min-w-0 space-y-4 sm:space-y-5"
            >
                <section
                    className={reviewPanel}
                    aria-labelledby="training-heading"
                >
                    <h2
                        id="training-heading"
                        className="mb-4 text-lg font-semibold"
                    >
                        Data Training
                    </h2>
                    <div className="flex flex-col gap-4">
                        <CatalogSelect
                            id="trainer"
                            label="Trainer"
                            selected={trainer}
                            options={form.trainers}
                            onChange={setTrainerId}
                        />
                        <CatalogSelect
                            id="training"
                            label="Training"
                            selected={training}
                            options={form.trainings}
                            onChange={setTrainingId}
                        />
                        <div className="min-w-0 space-y-1">
                            <label
                                htmlFor="training-date"
                                className="block font-medium"
                            >
                                Tanggal training
                            </label>
                            <input
                                ref={dateInput}
                                type="date"
                                id="training-date"
                                name="training_date"
                                className={inputClass}
                                min={form.training_dates.min}
                                max={form.training_dates.max}
                                value={trainingDate}
                                onChange={(event) => {
                                    setChosenDate(event.target.value);
                                    setDateError('');
                                }}
                                onBlur={(event) => {
                                    if (event.currentTarget.value === '')
                                        setChosenDate(null);
                                }}
                                aria-invalid={dateMessage ? true : undefined}
                                aria-describedby={
                                    dateMessage
                                        ? 'training-date-hint training-date-error'
                                        : 'training-date-hint'
                                }
                                required
                            />
                            <p
                                id="training-date-hint"
                                className="text-sm text-slate-700"
                            >
                                Ubah tanggal jika training berlangsung pada hari
                                lain.
                            </p>
                            {dateMessage && (
                                <p
                                    id="training-date-error"
                                    role="alert"
                                    className="text-sm text-red-800"
                                >
                                    {dateMessage}
                                </p>
                            )}
                        </div>
                    </div>
                </section>
                <section
                    className={reviewPanel}
                    aria-labelledby="rating-heading"
                >
                    <h2
                        id="rating-heading"
                        className="mb-4 text-lg font-semibold"
                    >
                        Penilaian
                    </h2>
                    <ol role="list" className="divide-y divide-slate-200">
                        {form.questions.map((question, index) => (
                            <li
                                key={question.id}
                                className="py-4 first:pt-0 last:pb-0"
                            >
                                <StarRating
                                    id={question.id}
                                    position={index + 1}
                                    prompt={question.text}
                                    value={ratings[question.version_id]}
                                    onChange={(value) =>
                                        setRatings((current) => ({
                                            ...current,
                                            [question.version_id]: value,
                                        }))
                                    }
                                />
                            </li>
                        ))}
                    </ol>
                </section>
                <section
                    className={`${reviewPanel} space-y-2`}
                    aria-labelledby="comment-heading"
                >
                    <h2 id="comment-heading" className="text-lg font-semibold">
                        <label htmlFor="comment">
                            Komentar{' '}
                            <span className="text-sm font-normal text-slate-700">
                                (opsional)
                            </span>
                        </label>
                    </h2>
                    <textarea
                        id="comment"
                        name="comment"
                        value={comment}
                        rows={3}
                        maxLength={4000}
                        onChange={(event) => setComment(event.target.value)}
                        className={inputClass}
                    />
                </section>
            </fieldset>
            <section
                aria-label="Verifikasi keamanan dan pengiriman"
                className={`${reviewPanel} mt-4 flex flex-col gap-3 sm:mt-5`}
            >
                <div className="min-w-0 space-y-1">
                    <ManagedTurnstile
                        key={verificationAttempt}
                        siteKey={form.turnstile.site_key}
                        action={form.turnstile.action}
                        onToken={setToken}
                    />
                    <a
                        href="https://developers.cloudflare.com/turnstile/reference/turnstile-privacy-addendum/"
                        className="inline-flex min-h-11 items-center rounded-sm text-sm text-[#075e80] underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        target="_blank"
                        rel="noreferrer"
                    >
                        Privasi verifikasi
                    </a>
                </div>
                <button
                    type="submit"
                    className={`${buttonClass} min-h-12 w-full enabled:shadow-[0_2px_0_var(--color-review-neon)] disabled:cursor-not-allowed`}
                    disabled={!complete || !token || busy}
                >
                    {busy ? 'Sedang mengirim…' : 'Kirim evaluasi'}
                </button>
                <p className="sr-only" role="status">
                    {busy ? 'Sedang mengirim evaluasi…' : ''}
                </p>
            </section>
        </form>
    );
}

export default function Welcome({ form }: { form: ReviewFormData | null }) {
    return (
        <ReviewLayout title="AMG Training Evaluation">
            <div className="mx-auto flex max-w-6xl flex-col items-center gap-4 pt-3 text-center sm:pt-5">
                <span
                    aria-hidden="true"
                    className="h-1 w-12 rounded-full bg-review-neon"
                />
                <h1
                    lang="en"
                    className="font-review-display text-[clamp(2.25rem,0.75rem_+_5.25vw,4.375rem)] leading-[0.95] font-bold tracking-[-0.045em] wrap-anywhere text-ink"
                >
                    <span className="block text-review-blue">AMG Training</span>
                    <span className="block text-[1.14em]">Evaluation</span>
                </h1>
                {form && (
                    <p className="max-w-[55ch] text-base leading-relaxed text-balance text-slate-700">
                        Berikan penilaian Anda untuk membantu kami meningkatkan
                        kualitas trainer dan training AMG.
                    </p>
                )}
            </div>
            {form ? (
                <ReviewForm form={form} />
            ) : (
                <p
                    role="status"
                    className={`${reviewPanel} mx-auto mt-7 max-w-6xl`}
                >
                    Formulir evaluasi belum tersedia. Silakan coba lagi nanti.
                </p>
            )}
        </ReviewLayout>
    );
}
