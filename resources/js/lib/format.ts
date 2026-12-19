/** Display helpers. Money arrives as integer minor units and is only formatted here. */
export function formatMoney(amount: number, currency: string): string {
    // Remember the sign separately so the maths below works on a positive number.
    const sign = amount < 0 ? '-' : '';
    // Work only with the positive size of the amount, so padding works for negatives too.
    const value = Math.abs(amount);
    // Whole units: integer division by 100 drops the cents, then add thousands commas (1,234).
    const whole = Math.trunc(value / 100).toLocaleString('en-US');

    // Cents: the remainder after dividing by 100, padded to two digits (5 becomes "05").
    // Only integers are used, never decimals, so no rounding errors can appear.
    return `${sign}${currency} ${whole}.${String(value % 100).padStart(2, '0')}`;
}

/** "2030-01-10T14:05" -> "14:05". Flight times are local airport times, so no time zone maths. */
export const timeOf = (value: string): string => value.slice(11, 16);

/** "2030-01-10T14:05" -> "Thu, 10 Jan 2030". Uses only the date part of the text. */
export function dayOf(value: string): string {
    // Split "YYYY-MM-DD" into numbers.
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    // month - 1 because JavaScript months start at 0. Building the date from parts avoids
    // time zone shifts that parsing an ISO string could cause.
    return new Date(year, month - 1, day).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

/** Minutes -> "2h 05m". Minutes are padded to two digits. */
export const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

/** "premium_economy" or "a.b" -> "Premium economy": separators become spaces, first letter upper. */
export const humanize = (value: string): string =>
    value.replace(/[_.]/g, ' ').replace(/^./, (c) => c.toUpperCase());
