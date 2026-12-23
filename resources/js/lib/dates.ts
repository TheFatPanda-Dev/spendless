/**
 * Calendar dates in the user's chosen format (Settings > Wallets > Date format). The
 * choice is separate from the number format. The values match DateFormatOptions.php.
 */
export type DateFormat =
    | 'MM/DD/YYYY'
    | 'DD/MM/YYYY'
    | 'DD.MM.YYYY'
    | 'YYYY-MM-DD';

export const DEFAULT_DATE_FORMAT: DateFormat = 'MM/DD/YYYY';

const pad = (value: number, length = 2): string =>
    String(value).padStart(length, '0');

function write(
    year: number,
    month: number,
    day: number,
    format: DateFormat,
): string {
    return format
        .replace('YYYY', pad(year, 4))
        .replace('MM', pad(month))
        .replace('DD', pad(day));
}

function isRealDate(year: number, month: number, day: number): boolean {
    const date = new Date(Date.UTC(year, month - 1, day));

    return (
        year >= 1000 &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

/** "12/23/2026" for a YYYY-MM-DD date. Text that isn't one comes back unchanged. */
export function formatDate(date: string, format: DateFormat): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);

    return match
        ? write(Number(match[1]), Number(match[2]), Number(match[3]), format)
        : date;
}

/** "Wednesday, 12/23/2026" for a YYYY-MM-DD date. */
export function formatWeekdayDate(date: string, format: DateFormat): string {
    const weekday = new Intl.DateTimeFormat('en-GB', {
        weekday: 'long',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));

    return `${weekday}, ${formatDate(date, format)}`;
}

/** "14:05" in the viewer's time zone, for a moment in time. */
export function formatTime(moment: Date): string {
    return `${pad(moment.getHours())}:${pad(moment.getMinutes())}`;
}

/** The day of a moment in time, in the viewer's time zone. */
export function formatMomentDate(moment: Date, format: DateFormat): string {
    return write(
        moment.getFullYear(),
        moment.getMonth() + 1,
        moment.getDate(),
        format,
    );
}

/** "12/23/2026, 14:05" in the viewer's time zone, for an ISO timestamp. */
export function formatDateTime(
    value: string | null,
    format: DateFormat,
): string {
    if (!value) {
        return 'Never';
    }

    const moment = new Date(value);

    return Number.isNaN(moment.getTime())
        ? value
        : `${formatMomentDate(moment, format)}, ${formatTime(moment)}`;
}

/**
 * Reads a typed date in the user's format into YYYY-MM-DD, or null when it isn't a
 * real date. Takes any separator, one-digit days and months, a two-digit year
 * ("1/5/26") and eight digits with no separators ("12232026").
 */
export function parseTypedDate(
    text: string,
    format: DateFormat,
): string | null {
    const order = format.split(/[^A-Z]+/);
    const digits = text.trim();
    let parts = digits.split(/[\s./-]+/).filter(Boolean);

    if (/^\d{8}$/.test(digits)) {
        let from = 0;
        parts = order.map((part) => digits.slice(from, (from += part.length)));
    }

    if (parts.length !== 3 || parts.some((part) => !/^\d+$/.test(part))) {
        return null;
    }

    const yearText = parts[order.indexOf('YYYY')];
    const month = Number(parts[order.indexOf('MM')]);
    const day = Number(parts[order.indexOf('DD')]);
    const year = Number(yearText) + (yearText.length === 2 ? 2000 : 0);

    return isRealDate(year, month, day)
        ? write(year, month, day, 'YYYY-MM-DD')
        : null;
}
