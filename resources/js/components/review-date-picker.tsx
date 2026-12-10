import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { inputClass } from '@/components/admin-ui';

const wibDate = new Intl.DateTimeFormat('en-CA', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    timeZone: 'Asia/Jakarta',
});
const dateLabel = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeZone: 'UTC',
});
const monthLabel = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});
const weekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const arrowDays: Record<string, number> = {
    ArrowLeft: -1,
    ArrowRight: 1,
    ArrowUp: -7,
    ArrowDown: 7,
};
const calendarButton =
    'cursor-pointer rounded-lg focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-blue-600';

function dateKey(date: Date) {
    return date.toISOString().slice(0, 10);
}

function parseDate(value: string) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const date = new Date(`${value}T00:00:00Z`);
    return !Number.isNaN(date.getTime()) && dateKey(date) === value
        ? date
        : null;
}

function shiftDate(date: Date, days: number) {
    const next = new Date(date);
    next.setUTCDate(next.getUTCDate() + days);
    return next;
}

function mondayOffset(date: Date) {
    return (date.getUTCDay() + 6) % 7;
}

type DatePickerProps = { error?: string } & (
    | {
          mode: 'day';
          value: string;
          today: string;
          onChange: (day: string) => void;
      }
    | {
          mode: 'range';
          from: string;
          to: string;
          onChange: (from: string, to: string) => void;
      }
);

export function ReviewDatePicker(props: DatePickerProps) {
    const singleDay = props.mode === 'day';
    const { error } = props;
    const from = singleDay ? props.value : props.from;
    const to = singleDay ? props.value : props.to;
    const fieldLabel = singleDay
        ? 'Tanggal training (WIB)'
        : 'Tanggal kirim (WIB)';
    const id = useId();
    const trigger = useRef<HTMLButtonElement>(null);
    const calendar = useRef<HTMLDialogElement>(null);
    const [today, setToday] = useState(() =>
        singleDay ? props.today : wibDate.format(new Date()),
    );
    const [focusedDay, setFocusedDay] = useState(today);
    const [firstDay, setFirstDay] = useState('');
    const visibleDate = new Date(`${focusedDay}T00:00:00Z`);
    const monthStart = new Date(visibleDate);
    monthStart.setUTCDate(1);
    const nextMonth = new Date(monthStart);
    nextMonth.setUTCMonth(nextMonth.getUTCMonth() + 1);
    const daysInMonth = shiftDate(nextMonth, -1).getUTCDate();
    const todayDate = new Date(`${today}T00:00:00Z`);
    const start = parseDate(from);
    const end = parseDate(to);
    let label = singleDay
        ? from === 'unknown'
            ? 'Tanpa tanggal training'
            : 'Semua hari'
        : 'Semua tanggal';
    if (start && end) {
        label =
            from === to
                ? dateLabel.format(start)
                : `${dateLabel.format(start)} – ${dateLabel.format(end)}`;
    } else if (start) {
        label = `Sejak ${dateLabel.format(start)}`;
    } else if (end) {
        label = `Sampai ${dateLabel.format(end)}`;
    }
    if (singleDay && error) label = 'Pilih tanggal';
    const presets = singleDay
        ? [
              ['Hari ini', today, today],
              ['Semua hari', 'all', 'all'],
              ['Tanpa tanggal', 'unknown', 'unknown'],
          ]
        : [
              ['Hari ini', today, today],
              [
                  'Minggu ini',
                  dateKey(shiftDate(todayDate, -mondayOffset(todayDate))),
                  dateKey(shiftDate(todayDate, 6 - mondayOffset(todayDate))),
              ],
              ['7 hari', dateKey(shiftDate(todayDate, -6)), today],
              ['30 hari', dateKey(shiftDate(todayDate, -29)), today],
              ['Semua', '', ''],
          ];

    function applyRange(rangeStart: string, rangeEnd: string) {
        const panel = calendar.current;
        if (panel?.hidePopover) panel.hidePopover();
        else panel?.close();
        trigger.current?.focus();
        if (singleDay) props.onChange(rangeStart);
        else props.onChange(rangeStart, rangeEnd);
    }

    function moveFocus(event: KeyboardEvent<HTMLButtonElement>, date: Date) {
        const offset = arrowDays[event.key];
        if (offset === undefined) return;
        event.preventDefault();
        const key = dateKey(shiftDate(date, offset));
        if (!parseDate(key)) return;
        setFocusedDay(key);
        requestAnimationFrame(() => {
            calendar.current
                ?.querySelector<HTMLButtonElement>(`[data-day="${key}"]`)
                ?.focus();
        });
    }

    return (
        <>
            <span id={`${id}-label`} className="block text-sm font-semibold">
                {fieldLabel}
            </span>
            <button
                ref={trigger}
                id={`${id}-trigger`}
                type="button"
                popoverTarget={id}
                aria-haspopup="dialog"
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                aria-labelledby={`${id}-label ${id}-value`}
                className={`${inputClass} flex cursor-pointer items-center gap-2 text-left text-sm hover:bg-slate-50`}
                onClick={() => {
                    const current = singleDay
                        ? props.today
                        : wibDate.format(new Date());
                    setToday(current);
                    setFocusedDay(start ? from : end ? to : current);
                    setFirstDay('');
                    if (!calendar.current?.showPopover)
                        calendar.current?.showModal();
                }}
            >
                <CalendarDays
                    size={17}
                    className="shrink-0 text-blue-700"
                    aria-hidden="true"
                />
                <span id={`${id}-value`} className="flex-1">
                    {label}
                </span>
                <ChevronDown
                    size={16}
                    className="shrink-0 text-slate-600"
                    aria-hidden="true"
                />
            </button>
            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="text-sm text-red-800"
                >
                    {error}
                </p>
            )}
            <dialog
                popover="auto"
                ref={calendar}
                id={id}
                aria-labelledby={`${id}-label`}
                className="review-calendar max-h-[calc(100dvh-2rem)] w-[min(22.5rem,calc(100vw-2rem))] overflow-auto rounded-xl border border-slate-200 bg-white p-3 text-ink shadow-xl sm:p-4"
            >
                <p className="mb-2 text-sm font-semibold">{fieldLabel}</p>
                <div className="mb-3 flex flex-wrap gap-1">
                    {presets.map(([name, rangeStart, rangeEnd]) => (
                        <button
                            key={name}
                            type="button"
                            aria-pressed={
                                !firstDay &&
                                from === rangeStart &&
                                to === rangeEnd
                            }
                            className={`${calendarButton} min-h-9 bg-slate-100 px-2 text-xs font-semibold text-slate-700 hover:bg-blue-100 aria-pressed:bg-blue-100 aria-pressed:text-blue-800`}
                            onClick={() => applyRange(rangeStart, rangeEnd)}
                        >
                            {name}
                        </button>
                    ))}
                </div>
                <div className="mb-1 flex items-center justify-between">
                    <p className="font-bold capitalize" aria-live="polite">
                        {monthLabel.format(monthStart)}
                    </p>
                    <div className="flex">
                        {(
                            [
                                [-1, ChevronLeft, 'Bulan sebelumnya'],
                                [1, ChevronRight, 'Bulan berikutnya'],
                            ] as const
                        ).map(([step, Icon, name]) => (
                            <button
                                key={name}
                                type="button"
                                aria-label={name}
                                className={`${calendarButton} grid size-10 place-items-center text-blue-700 hover:bg-blue-50`}
                                onClick={() => {
                                    const next = new Date(monthStart);
                                    next.setUTCMonth(next.getUTCMonth() + step);
                                    const key = dateKey(next);
                                    if (parseDate(key)) setFocusedDay(key);
                                }}
                            >
                                <Icon size={19} aria-hidden="true" />
                            </button>
                        ))}
                    </div>
                </div>
                <div className="grid grid-cols-7 gap-y-1 text-center text-sm">
                    {weekdays.map((day) => (
                        <span
                            key={day}
                            aria-hidden="true"
                            className="py-1 text-xs font-medium text-slate-600"
                        >
                            {day}
                        </span>
                    ))}
                    {Array.from(
                        { length: mondayOffset(monthStart) },
                        (_, index) => (
                            <span key={`empty-${index}`} />
                        ),
                    )}
                    {Array.from({ length: daysInMonth }, (_, index) => {
                        const date = shiftDate(monthStart, index);
                        const key = dateKey(date);
                        const boundary = firstDay
                            ? key === firstDay
                            : key === from || key === to;
                        const inRange = !firstDay && key >= from && key <= to;
                        return (
                            <div
                                key={key}
                                className={
                                    inRange && from !== to
                                        ? 'bg-blue-50'
                                        : undefined
                                }
                            >
                                <button
                                    data-day={key}
                                    type="button"
                                    tabIndex={key === focusedDay ? 0 : -1}
                                    aria-label={dateLabel.format(date)}
                                    aria-current={
                                        key === today ? 'date' : undefined
                                    }
                                    aria-pressed={boundary || inRange}
                                    className={`${calendarButton} mx-auto grid aspect-square w-full max-w-10 place-items-center rounded-full tabular-nums ${boundary ? 'bg-blue-700 font-bold text-white hover:bg-blue-800' : 'hover:bg-blue-100 aria-current:font-bold aria-current:text-blue-800'}`}
                                    onKeyDown={(event) =>
                                        moveFocus(event, date)
                                    }
                                    onClick={() => {
                                        if (singleDay) {
                                            applyRange(key, key);
                                            return;
                                        }
                                        if (!firstDay) {
                                            setFirstDay(key);
                                            setFocusedDay(key);
                                            return;
                                        }
                                        const [rangeStart, rangeEnd] = [
                                            firstDay,
                                            key,
                                        ].sort();
                                        applyRange(rangeStart, rangeEnd);
                                    }}
                                >
                                    {index + 1}
                                </button>
                            </div>
                        );
                    })}
                </div>
                <p
                    className="mt-3 text-center text-sm text-slate-600"
                    aria-live="polite"
                >
                    {singleDay
                        ? 'Pilih tanggal training.'
                        : firstDay
                          ? 'Pilih tanggal kedua.'
                          : 'Pilih tanggal pertama.'}
                </p>
            </dialog>
        </>
    );
}
