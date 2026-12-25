const steps: [Intl.RelativeTimeFormatUnit, number][] = [['year', 31_536_000], ['month', 2_592_000], ['day', 86_400], ['hour', 3600], ['minute', 60]];

/** "3 hours ago", "in 13 days", in the language of the reader. */
export function ago(date: string, locale: string): string {
    const seconds = (new Date(date).getTime() - Date.now()) / 1000;
    const [unit, size] = steps.find(([, size]) => Math.abs(seconds) >= size) ?? (['second', 1] as const);
    return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(Math.round(seconds / size), unit);
}

export const exactly = (date: string, locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit' }).format(new Date(date));

/** "340 ms", "8 sec". */
export const lasted = (ms: number, locale: string) =>
    new Intl.NumberFormat(locale, { style: 'unit', unit: ms < 1000 ? 'millisecond' : 'second', unitDisplay: 'short', maximumFractionDigits: 1 }).format(ms < 1000 ? ms : ms / 1000);

export const number = (value: number, locale: string) => new Intl.NumberFormat(locale).format(value);

/** A name from outside stands in a sentence without turning its direction. */
export const apart = (name: string) => `\u2068${name}\u2069`;
