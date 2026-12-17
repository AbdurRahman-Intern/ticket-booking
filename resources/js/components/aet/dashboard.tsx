/** Building blocks for the dashboards: banner, stat tiles with sparklines, donut, panels. */
import { Link } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    ChevronRight,
    Plane,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export const tones = {
    brand: 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-400',
    blue: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-400',
    amber: 'bg-orange-100 text-orange-600 dark:bg-orange-950 dark:text-orange-400',
    violet: 'bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-400',
    green: 'bg-green-100 text-green-600 dark:bg-green-950 dark:text-green-400',
};
export type Tone = keyof typeof tones;
const lineColor: Record<Tone, string> = {
    brand: '#2563eb',
    blue: '#0ea5e9',
    amber: '#f97316',
    violet: '#8b5cf6',
    green: '#16a34a',
};

/** Percent change of the latest week against the week before. Null when there is no base. */
export function trendOf(values: number[]): number | null {
    const recent = values.slice(-7).reduce((a, b) => a + b, 0);
    const before = values.slice(-14, -7).reduce((a, b) => a + b, 0);

    return before > 0 ? ((recent - before) / before) * 100 : null;
}

export function Sparkline({
    values,
    tone = 'brand',
    className,
}: {
    values: number[];
    tone?: Tone;
    className?: string;
}) {
    const max = Math.max(...values, 1);
    const step = 100 / Math.max(values.length - 1, 1);
    const points = values.map(
        (v, i) =>
            `${(i * step).toFixed(1)},${(28 - (v / max) * 24).toFixed(1)}`,
    );
    const color = lineColor[tone];

    return (
        <svg
            viewBox="0 0 100 30"
            preserveAspectRatio="none"
            aria-hidden
            className={cn('h-9 w-24', className)}
        >
            <polygon
                points={`0,30 ${points.join(' ')} 100,30`}
                fill={color}
                opacity="0.12"
            />
            <polyline
                points={points.join(' ')}
                fill="none"
                stroke={color}
                strokeWidth="1.8"
                vectorEffect="non-scaling-stroke"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function StatTile({
    label,
    value,
    icon: Icon,
    tone = 'brand',
    series,
    hint,
    href,
}: {
    label: string;
    value: ReactNode;
    icon: LucideIcon;
    tone?: Tone;
    series?: number[];
    hint?: string | null;
    href?: string;
}) {
    const trend = series ? trendOf(series) : null;
    const body = (
        <div className="flex h-full flex-col gap-1.5 rounded-2xl border border-line bg-surface p-4 shadow-xs transition-shadow hover:shadow-md">
            <div className="flex items-center gap-3">
                <span
                    className={cn(
                        'grid size-11 shrink-0 place-items-center rounded-xl',
                        tones[tone],
                    )}
                >
                    <Icon className="size-5" aria-hidden />
                </span>
                <p className="text-sm leading-tight font-medium text-soft">
                    {label}
                </p>
            </div>
            <p className="font-display text-2xl font-extrabold tracking-tight tabular-nums">
                {value}
            </p>
            <div className="mt-auto flex items-end justify-between gap-2">
                {trend !== null ? (
                    <p
                        className={cn(
                            'flex items-center gap-0.5 text-xs font-semibold',
                            trend >= 0 ? 'text-success' : 'text-danger',
                        )}
                    >
                        {trend >= 0 ? (
                            <ArrowUpRight className="size-3.5" />
                        ) : (
                            <ArrowDownRight className="size-3.5" />
                        )}
                        {Math.abs(trend).toFixed(1)}%{' '}
                        <span className="font-normal text-soft">
                            vs prior week
                        </span>
                    </p>
                ) : (
                    <p className="text-xs text-soft">{hint ?? '\u00a0'}</p>
                )}
                {series && (
                    <Sparkline
                        values={series}
                        tone={tone}
                        className="h-8 w-20 shrink-0"
                    />
                )}
            </div>
        </div>
    );

    return href ? (
        <Link
            href={href}
            className="block rounded-2xl focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
        >
            {body}
        </Link>
    ) : (
        body
    );
}

/** Red banner with a mountain skyline, drawn in SVG so no image has to be downloaded. */
export function HeroBanner({
    eyebrow,
    title,
    text,
}: {
    eyebrow: string;
    title: string;
    text: string;
}) {
    return (
        <section className="relative isolate flex min-h-52 items-center overflow-hidden rounded-2xl bg-gradient-to-br from-[#0b1f3a] via-[#123a7a] to-[#2563eb] p-6 text-white sm:p-8">
            <svg
                aria-hidden
                className="absolute inset-0 -z-10 size-full"
                viewBox="0 0 800 260"
                preserveAspectRatio="xMaxYMax slice"
                fill="none"
            >
                <defs>
                    <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stopColor="#fff" stopOpacity="0" />
                        <stop
                            offset="1"
                            stopColor="#93c5fd"
                            stopOpacity="0.45"
                        />
                    </linearGradient>
                </defs>
                <rect width="800" height="260" fill="url(#sky)" />
                <circle
                    cx="610"
                    cy="120"
                    r="64"
                    fill="#bfdbfe"
                    opacity="0.28"
                />
                <path
                    d="M250 260 L420 120 L480 170 L560 80 L690 190 L740 150 L800 200 V260Z"
                    fill="#0b1f3a"
                    opacity="0.55"
                />
                <path
                    d="M330 260 L500 150 L560 200 L650 130 L800 230 V260Z"
                    fill="#06142a"
                    opacity="0.6"
                />
            </svg>
            <Plane
                aria-hidden
                className="absolute top-6 right-8 -z-0 hidden size-28 -rotate-12 text-white drop-shadow-xl md:block"
                strokeWidth={1.2}
            />
            <div className="relative max-w-md space-y-2">
                <p className="text-sm font-medium text-blue-100">{eyebrow}</p>
                <h2 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">
                    {title}
                </h2>
                <p className="text-sm text-blue-50/90">{text}</p>
            </div>
        </section>
    );
}

export function Panel({
    title,
    icon: Icon,
    action,
    children,
    className,
}: {
    title: string;
    icon?: LucideIcon;
    action?: { label: string; href: string };
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'min-w-0 rounded-2xl border border-line bg-surface p-5 shadow-xs',
                className,
            )}
        >
            <header className="mb-4 flex items-center justify-between gap-3">
                <h2 className="flex items-center gap-2 font-display text-[15px] font-bold">
                    {Icon && <Icon className="size-4 text-brand" aria-hidden />}{' '}
                    {title}
                </h2>
                {action && (
                    <Link
                        href={action.href}
                        className="flex items-center gap-0.5 text-xs font-semibold text-brand hover:underline"
                    >
                        {action.label}{' '}
                        <ChevronRight className="size-3.5" aria-hidden />
                    </Link>
                )}
            </header>
            {children}
        </section>
    );
}

export function FeatureList({
    items,
}: {
    items: { icon: LucideIcon; label: string }[];
}) {
    return (
        <ul className="grid h-full content-center gap-1 rounded-2xl border border-line bg-surface p-3 shadow-xs">
            {items.map(({ icon: Icon, label }) => (
                <li
                    key={label}
                    className="flex items-center gap-3 rounded-xl px-2 py-2 text-sm font-semibold"
                >
                    <span className="grid size-9 place-items-center rounded-lg bg-brand-soft text-brand">
                        <Icon className="size-4" aria-hidden />
                    </span>
                    {label}
                </li>
            ))}
        </ul>
    );
}

export function QuickActions({
    items,
    cols = 'sm:grid-cols-4',
}: {
    items: { label: string; href: string; icon: LucideIcon }[];
    cols?: string;
}) {
    return (
        <div className={cn('grid grid-cols-2 gap-2', cols)}>
            {items.map(({ label, href, icon: Icon }) => (
                <Link
                    key={label}
                    href={href}
                    className="flex flex-col items-center gap-1.5 rounded-xl border border-line p-3 text-center text-xs font-semibold transition-colors hover:border-brand hover:bg-brand-soft hover:text-brand"
                >
                    <Icon className="size-5 text-brand" aria-hidden />
                    {label}
                </Link>
            ))}
        </div>
    );
}

export function Donut({
    items,
    label,
}: {
    items: { label: string; count: number; color: string }[];
    label: string;
}) {
    const total = items.reduce((sum, i) => sum + i.count, 0);
    const radius = 42;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return (
        <div className="flex flex-col items-center gap-5">
            <div className="relative size-40 shrink-0">
                <svg
                    viewBox="0 0 100 100"
                    className="size-full -rotate-90"
                    role="img"
                    aria-label={`${label}: ${total}`}
                >
                    <circle
                        cx="50"
                        cy="50"
                        r={radius}
                        fill="none"
                        stroke="var(--line)"
                        strokeWidth="12"
                    />
                    {total > 0 &&
                        items.map((i) => {
                            const length = (i.count / total) * circumference;
                            const circle = (
                                <circle
                                    key={i.label}
                                    cx="50"
                                    cy="50"
                                    r={radius}
                                    fill="none"
                                    stroke={i.color}
                                    strokeWidth="12"
                                    strokeDasharray={`${length} ${circumference - length}`}
                                    strokeDashoffset={-offset}
                                />
                            );
                            offset += length;

                            return circle;
                        })}
                </svg>
                <div className="absolute inset-0 grid place-content-center text-center">
                    <span className="font-display text-2xl font-extrabold tabular-nums">
                        {total.toLocaleString('en-US')}
                    </span>
                    <span className="text-xs text-soft">{label}</span>
                </div>
            </div>
            <ul className="w-full space-y-1.5 text-sm">
                {items.map((i) => (
                    <li
                        key={i.label}
                        className="flex items-center justify-between gap-3"
                    >
                        <span className="flex items-center gap-2">
                            <span
                                className="size-2.5 rounded-full"
                                style={{ background: i.color }}
                            />
                            {i.label}
                        </span>
                        <span className="whitespace-nowrap text-soft tabular-nums">
                            {i.count.toLocaleString('en-US')} ·{' '}
                            {total
                                ? ((i.count / total) * 100).toFixed(1)
                                : '0.0'}
                            %
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function MiniBars({
    values,
    className,
}: {
    values: number[];
    className?: string;
}) {
    const max = Math.max(...values, 1);

    return (
        <div aria-hidden className={cn('flex h-16 items-end gap-1', className)}>
            {values.map((v, i) => (
                <span
                    key={i}
                    className="flex-1 rounded-t bg-brand"
                    style={{
                        height: `${Math.max((v / max) * 100, 4)}%`,
                        opacity: 0.45 + (i / values.length) * 0.55,
                    }}
                />
            ))}
        </div>
    );
}
