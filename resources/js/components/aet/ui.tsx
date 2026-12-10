/** Small reusable building blocks used across the whole application. */
import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    Ban,
    BookOpen,
    Building2,
    Check,
    ChevronRight,
    CircleCheck,
    Clock,
    Inbox,
    Monitor,
    Moon,
    Plane,
    RotateCcw,
    Sun,
    Ticket,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Card } from '@/components/ui/card';
import { useAppearance } from '@/hooks/use-appearance';
import { formatMoney, humanize } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { MoneyValue, PriceBreakdownData, StatData } from '@/types';

export function Logo({
    light = false,
    compact = false,
}: {
    light?: boolean;
    compact?: boolean;
}) {
    return (
        <span className="inline-flex items-center gap-2.5">
            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-brand text-white">
                <Plane className="size-5 -rotate-12" aria-hidden />
            </span>
            {!compact && (
                <span className="leading-tight">
                    <span
                        className={cn(
                            'block font-display text-[16px] font-extrabold tracking-tight',
                            light ? 'text-white' : 'text-ink',
                        )}
                    >
                        AET Tickets
                    </span>
                    <span
                        className={cn(
                            'block text-[10px] font-medium',
                            light ? 'text-sky-200' : 'text-soft',
                        )}
                    >
                        Afghan Etimad Travel Agency
                    </span>
                </span>
            )}
        </span>
    );
}

export function CurrencyDisplay({
    value,
    className,
}: {
    value: MoneyValue;
    className?: string;
}) {
    return (
        <span className={cn('tabular-nums', className)}>
            {formatMoney(value.amount, value.currency)}
        </span>
    );
}

const tones: Record<string, string> = {
    green: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    red: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    blue: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    gray: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
};
const statusTone: Record<string, keyof typeof tones> = {
    active: 'green',
    approved: 'green',
    ticketed: 'green',
    issued: 'green',
    connected: 'green',
    handled: 'green',
    deposit: 'green',
    pending: 'amber',
    requested: 'amber',
    processing: 'amber',
    reconciliation: 'amber',
    ticketing: 'amber',
    new: 'amber',
    reserve: 'amber',
    rejected: 'red',
    failed: 'red',
    suspended: 'red',
    reserved: 'blue',
    booking_payment: 'blue',
    refunded: 'blue',
    refund: 'blue',
};

export function StatusBadge({ status }: { status: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
                tones[statusTone[status] ?? 'gray'],
            )}
        >
            {humanize(status)}
        </span>
    );
}

export function Breadcrumb({
    items,
}: {
    items: { label: string; href?: string }[];
}) {
    return (
        <nav
            aria-label="Breadcrumb"
            className="no-print flex items-center gap-1 text-xs text-soft"
        >
            {items.map((item, i) => (
                <span key={item.label} className="flex items-center gap-1">
                    {i > 0 && <ChevronRight className="size-3" aria-hidden />}
                    {item.href ? (
                        <Link href={item.href} className="hover:text-ink">
                            {item.label}
                        </Link>
                    ) : (
                        <span>{item.label}</span>
                    )}
                </span>
            ))}
        </nav>
    );
}

export function PageHeader({
    title,
    description,
    status,
    children,
}: {
    title: string;
    description?: string | null;
    status?: string;
    children?: ReactNode;
}) {
    return (
        <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div className="space-y-1">
                <Breadcrumb
                    items={[
                        { label: 'Home', href: '/dashboard' },
                        { label: title },
                    ]}
                />
                <h1 className="flex flex-wrap items-center gap-3 text-2xl font-bold tracking-tight">
                    {title} {status && <StatusBadge status={status} />}
                </h1>
                {description && (
                    <p className="max-w-2xl text-sm text-soft">{description}</p>
                )}
            </div>
            {children && (
                <div className="no-print flex flex-wrap gap-2">{children}</div>
            )}
        </header>
    );
}

const statIcons: Record<string, LucideIcon> = {
    building: Building2,
    check: CircleCheck,
    ban: Ban,
    users: Users,
    booking: BookOpen,
    ticket: Ticket,
    clock: Clock,
    refund: RotateCcw,
    sales: TrendingUp,
    wallet: Wallet,
    plane: Plane,
    revenue: ArrowLeftRight,
};

export function StatisticsCard({ stat }: { stat: StatData }) {
    const Icon = statIcons[stat.icon] ?? Check;

    return (
        <Card className="p-4">
            <div className="flex items-start justify-between gap-2">
                <p className="text-xs font-medium text-soft">{stat.label}</p>
                <Icon className="size-4 shrink-0 text-brand" aria-hidden />
            </div>
            <p className="mt-2 text-xl font-bold tracking-tight">
                {typeof stat.value === 'number' ? (
                    stat.value.toLocaleString('en-US')
                ) : (
                    <CurrencyDisplay value={stat.value} />
                )}
            </p>
            {stat.hint && <p className="mt-1 text-xs text-soft">{stat.hint}</p>}
        </Card>
    );
}

export function WalletCard({
    available,
    reserved,
    currency,
    pending,
}: {
    available: number;
    reserved: number;
    currency: string;
    pending?: number;
}) {
    return (
        <div className="relative overflow-hidden rounded-2xl bg-navy p-6 text-white">
            <Plane
                className="absolute -right-4 -bottom-6 size-36 -rotate-12 text-white/5"
                aria-hidden
            />
            <p className="flex items-center gap-2 text-sm text-sky-200">
                <Wallet className="size-4" aria-hidden /> Available wallet
                balance
            </p>
            <p className="mt-1 text-3xl font-bold tracking-tight tabular-nums">
                {formatMoney(available, currency)}
            </p>
            <dl className="mt-5 flex flex-wrap gap-8 text-sm">
                <div>
                    <dt className="text-sky-200">Reserved</dt>
                    <dd className="font-semibold tabular-nums">
                        {formatMoney(reserved, currency)}
                    </dd>
                </div>
                {pending !== undefined && (
                    <div>
                        <dt className="text-sky-200">Pending deposits</dt>
                        <dd className="font-semibold tabular-nums">
                            {formatMoney(pending, currency)}
                        </dd>
                    </div>
                )}
            </dl>
        </div>
    );
}

export function PriceBreakdown({ price }: { price: PriceBreakdownData }) {
    const lines: [string, number][] = [
        ['Ticket fare', price.fare],
        ['Airline taxes', price.taxes],
        ['Supplier charges', price.supplierFees],
        ['Platform service fee', price.serviceFee],
    ];

    return (
        <dl className="space-y-2 text-sm">
            {lines.map(([label, amount]) => (
                <div key={label} className="flex justify-between gap-4">
                    <dt className="text-soft">{label}</dt>
                    <dd className="tabular-nums">
                        {formatMoney(amount, price.currency)}
                    </dd>
                </div>
            ))}
            <div className="flex justify-between gap-4 border-t border-line pt-3 text-base font-bold">
                <dt>Total</dt>
                <dd className="tabular-nums">
                    {formatMoney(price.total, price.currency)}
                </dd>
            </div>
        </dl>
    );
}

export function EmptyState({
    title,
    text,
    children,
}: {
    title: string;
    text?: string;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-2 px-6 py-12 text-center">
            <Inbox className="size-8 text-soft" aria-hidden />
            <p className="font-semibold">{title}</p>
            {text && <p className="max-w-sm text-sm text-soft">{text}</p>}
            {children}
        </div>
    );
}

export function ErrorState({ message }: { message: string }) {
    return (
        <div
            role="alert"
            className="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
        >
            <AlertTriangle className="size-4 shrink-0" aria-hidden />
            {message}
        </div>
    );
}

export function Skeleton({ className }: { className?: string }) {
    return (
        <div
            aria-hidden
            className={cn(
                'animate-pulse rounded-md bg-slate-200 dark:bg-slate-800',
                className,
            )}
        />
    );
}

export function StepIndicator({
    steps,
    current,
}: {
    steps: string[];
    current: number;
}) {
    return (
        <ol className="no-print flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
            {steps.map((step, i) => (
                <li
                    key={step}
                    aria-current={i === current ? 'step' : undefined}
                    className={cn(
                        'flex items-center gap-2',
                        i === current ? 'font-semibold text-ink' : 'text-soft',
                    )}
                >
                    <span
                        className={cn(
                            'grid size-6 place-items-center rounded-full border text-xs',
                            i < current &&
                                'border-success bg-success text-white',
                            i === current && 'border-brand bg-brand text-white',
                        )}
                    >
                        {i < current ? <Check className="size-3.5" /> : i + 1}
                    </span>
                    {step}
                </li>
            ))}
        </ol>
    );
}

export function ThemeToggle({ className }: { className?: string }) {
    const { appearance, updateAppearance } = useAppearance();
    const next =
        appearance === 'light'
            ? 'dark'
            : appearance === 'dark'
              ? 'system'
              : 'light';
    const Icon =
        appearance === 'light' ? Sun : appearance === 'dark' ? Moon : Monitor;

    return (
        <button
            type="button"
            onClick={() => updateAppearance(next)}
            title={`Theme: ${appearance}. Click for ${next}.`}
            aria-label={`Switch theme to ${next}`}
            className={cn(
                'grid size-9 cursor-pointer place-items-center rounded-lg hover:bg-slate-500/10 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none',
                className,
            )}
        >
            <Icon className="size-4" />
        </button>
    );
}

export function Tabs({
    tabs,
}: {
    tabs: { label: string; url: string; active: boolean }[];
}) {
    return (
        <nav className="flex gap-1 overflow-x-auto border-b border-line">
            {tabs.map((tab) => (
                <Link
                    key={tab.label}
                    href={tab.url}
                    aria-current={tab.active ? 'page' : undefined}
                    className={cn(
                        '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                        tab.active
                            ? 'border-brand text-ink'
                            : 'border-transparent text-soft hover:text-ink',
                    )}
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}
