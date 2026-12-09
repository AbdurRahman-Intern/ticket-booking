import { Head } from '@inertiajs/react';
import ChartCard from '@/components/aet/charts';
import type { ChartData } from '@/components/aet/charts';
import {
    CurrencyDisplay,
    EmptyState,
    PageHeader,
    StatisticsCard,
    StatusBadge,
} from '@/components/aet/ui';
import { Card } from '@/components/ui/card';
import type { MoneyValue, StatData } from '@/types';

type Props = {
    stats: StatData[];
    money: StatData[];
    charts: ChartData[];
    activity: { title: string; meta: string; subject: string | null }[];
    transactions: {
        reference: string;
        type: string;
        description: string;
        amount: MoneyValue;
    }[];
};

export function TransactionList({ items }: { items: Props['transactions'] }) {
    return (
        <Card className="p-5">
            <h2 className="mb-2 text-sm font-semibold">
                Recent financial transactions
            </h2>
            {items.length === 0 && <EmptyState title="No transactions yet" />}
            <ul className="divide-y divide-line">
                {items.map((t) => (
                    <li
                        key={t.reference}
                        className="flex items-start justify-between gap-3 py-2.5 text-sm"
                    >
                        <span className="min-w-0">
                            <span className="block font-medium">
                                {t.description}
                            </span>
                            <span className="mt-1 flex flex-wrap items-center gap-2 text-xs text-soft">
                                {t.reference} <StatusBadge status={t.type} />
                            </span>
                        </span>
                        <CurrencyDisplay
                            value={t.amount}
                            className="shrink-0 font-semibold"
                        />
                    </li>
                ))}
            </ul>
        </Card>
    );
}

export default function AdminDashboard({
    stats,
    money,
    charts,
    activity,
    transactions,
}: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <PageHeader
                title="Dashboard"
                description="Sales volume, money held for others and platform revenue are shown separately."
            />
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {money.map((s) => (
                    <StatisticsCard key={s.label} stat={s} />
                ))}
            </div>
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                {stats.map((s) => (
                    <StatisticsCard key={s.label} stat={s} />
                ))}
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                {charts.map((c, i) => (
                    <ChartCard
                        key={c.title}
                        chart={c}
                        area={i === 1 || i === 3}
                    />
                ))}
                <Card className="p-5">
                    <h2 className="mb-2 text-sm font-semibold">
                        Recent activity
                    </h2>
                    {activity.length === 0 && (
                        <EmptyState title="No activity yet" />
                    )}
                    <ul className="divide-y divide-line">
                        {activity.map((a, i) => (
                            <li key={i} className="py-2 text-sm">
                                <span className="font-medium capitalize">
                                    {a.title}
                                </span>{' '}
                                <span className="text-soft">{a.subject}</span>
                                <span className="block text-xs text-soft">
                                    {a.meta}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
            <TransactionList items={transactions} />
        </>
    );
}
