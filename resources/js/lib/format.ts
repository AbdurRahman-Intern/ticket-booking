/** Display helpers. Money arrives as integer minor units and is only formatted here. */
export function formatMoney(amount: number, currency: string): string {
    const sign = amount < 0 ? '-' : '';
    const value = Math.abs(amount);
    const whole = Math.trunc(value / 100).toLocaleString('en-US');

    return `${sign}${currency} ${whole}.${String(value % 100).padStart(2, '0')}`;
}

/** "2030-01-10T14:05" -> "14:05". Flight times are local airport times, so no time zone maths. */
export const timeOf = (value: string): string => value.slice(11, 16);

export function dayOf(value: string): string {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

export const humanize = (value: string): string =>
    value.replace(/[_.]/g, ' ').replace(/^./, (c) => c.toUpperCase());
