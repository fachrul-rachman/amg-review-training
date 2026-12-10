import { Star } from 'lucide-react';
import { useState } from 'react';

const choices = [
    { value: 1, label: 'Sangat kurang' },
    { value: 2, label: 'Kurang' },
    { value: 3, label: 'Cukup' },
    { value: 4, label: 'Baik' },
    { value: 5, label: 'Sangat baik' },
];

export default function StarRating({
    id,
    position,
    prompt,
    value,
    onChange,
}: {
    id: number;
    position: number;
    prompt: string;
    value?: number;
    onChange: (value: number) => void;
}) {
    const name = `rating-${id}`;
    const [preview, setPreview] = useState<number>();
    const displayed = preview ?? value ?? 0;

    return (
        <fieldset className="min-w-0">
            <legend className="sr-only">
                {position}. {prompt}
            </legend>
            <div className="space-y-3">
                <div aria-hidden="true" className="flex items-start gap-3">
                    <span className="grid size-8 shrink-0 place-items-center rounded-md bg-review-neon/15 text-sm font-bold text-review-blue tabular-nums">
                        {position}
                    </span>
                    <p className="min-w-0 pt-1 font-medium wrap-anywhere whitespace-pre-line">
                        {prompt}
                    </p>
                </div>
                <div
                    className="grid max-w-[23rem] grid-cols-5 gap-1"
                    onPointerLeave={() => setPreview(undefined)}
                >
                    {choices.map((choice) => {
                        const inputId = `${name}-${choice.value}`;
                        return (
                            <div key={choice.value} className="relative">
                                <input
                                    id={inputId}
                                    name={name}
                                    type="radio"
                                    required
                                    value={choice.value}
                                    checked={value === choice.value}
                                    onChange={() => {
                                        setPreview(undefined);
                                        onChange(choice.value);
                                    }}
                                    className="peer sr-only"
                                />
                                <label
                                    htmlFor={inputId}
                                    onPointerEnter={(event) => {
                                        if (event.pointerType === 'mouse')
                                            setPreview(choice.value);
                                    }}
                                    className="flex h-full min-h-11 cursor-pointer flex-col items-center gap-1 rounded-md px-0.5 py-1 text-center peer-focus-visible:outline-2 peer-focus-visible:outline-brand peer-disabled:cursor-default"
                                >
                                    <Star
                                        aria-hidden="true"
                                        size={26}
                                        className={
                                            displayed >= choice.value
                                                ? 'shrink-0 fill-rating text-[#75550b]'
                                                : 'shrink-0 fill-none text-slate-500'
                                        }
                                    />
                                    <span
                                        className={`text-xs leading-tight text-slate-700 ${value === choice.value ? 'font-semibold text-ink' : ''}`}
                                    >
                                        {choice.label}
                                    </span>
                                </label>
                            </div>
                        );
                    })}
                </div>
            </div>
        </fieldset>
    );
}
