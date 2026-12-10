import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    ComposedChart,
    Legend,
    Line,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Card } from '@/components/ui/card';
import { formatMoney } from '@/lib/format';

export type ChartData = {
    title: string;
    data: { label: string; value: number }[];
    money: boolean;
    currency: string;
};

/** One series per chart keeps each figure easy to read; the title names it. */
export default function ChartCard({
    chart,
    area = false,
}: {
    chart: ChartData;
    area?: boolean;
}) {
    const format = (v: number) =>
        chart.money ? formatMoney(v, chart.currency) : String(v);
    const short = (v: number) =>
        new Intl.NumberFormat('en-US', { notation: 'compact' }).format(
            chart.money ? v / 100 : v,
        );
    const empty = chart.data.every((d) => d.value === 0);
    const Chart = area ? AreaChart : BarChart;

    return (
        <Card className="p-5">
            <h2 className="mb-4 text-sm font-semibold">
                {chart.title}{' '}
                {chart.money && (
                    <span className="font-normal text-soft">
                        ({chart.currency})
                    </span>
                )}
            </h2>
            {empty ? (
                <p className="grid h-52 place-items-center text-sm text-soft">
                    No data for this period yet.
                </p>
            ) : (
                <div className="h-52">
                    <ResponsiveContainer width="100%" height="100%">
                        <Chart
                            data={chart.data}
                            margin={{ left: -12, right: 4, top: 4 }}
                        >
                            <CartesianGrid
                                vertical={false}
                                stroke="var(--line)"
                            />
                            <XAxis
                                dataKey="label"
                                tick={{ fontSize: 11, fill: 'var(--soft)' }}
                                tickLine={false}
                                axisLine={false}
                            />
                            <YAxis
                                tick={{ fontSize: 11, fill: 'var(--soft)' }}
                                tickLine={false}
                                axisLine={false}
                                tickFormatter={short}
                                allowDecimals={false}
                            />
                            <Tooltip
                                cursor={{ fill: 'rgba(100,116,139,0.08)' }}
                                formatter={(v) => [
                                    format(Number(v)),
                                    chart.title,
                                ]}
                                contentStyle={{
                                    background: 'var(--surface)',
                                    border: '1px solid var(--line)',
                                    borderRadius: 8,
                                    fontSize: 12,
                                }}
                            />
                            {area ? (
                                <Area
                                    dataKey="value"
                                    stroke="#d91d2e"
                                    fill="#d91d2e"
                                    fillOpacity={0.12}
                                    strokeWidth={2}
                                />
                            ) : (
                                <Bar
                                    dataKey="value"
                                    fill="#d91d2e"
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={36}
                                />
                            )}
                        </Chart>
                    </ResponsiveContainer>
                </div>
            )}
        </Card>
    );
}

/** Bars for bookings and a line for tickets issued, per day. */
export function TrendChart({
    bookings,
    tickets,
}: {
    bookings: ChartData['data'];
    tickets: ChartData['data'];
}) {
    const data = bookings.map((b, i) => ({
        label: b.label,
        Bookings: b.value,
        'Tickets issued': tickets[i]?.value ?? 0,
    }));

    return (
        <div className="h-80">
            <ResponsiveContainer width="100%" height="100%">
                <ComposedChart
                    data={data}
                    margin={{ left: -16, right: 4, top: 4 }}
                >
                    <CartesianGrid vertical={false} stroke="var(--line)" />
                    <XAxis
                        dataKey="label"
                        tick={{ fontSize: 11, fill: 'var(--soft)' }}
                        tickLine={false}
                        axisLine={false}
                        interval="preserveStartEnd"
                    />
                    <YAxis
                        tick={{ fontSize: 11, fill: 'var(--soft)' }}
                        tickLine={false}
                        axisLine={false}
                        allowDecimals={false}
                    />
                    <Tooltip
                        cursor={{ fill: 'rgba(100,116,139,0.08)' }}
                        contentStyle={{
                            background: 'var(--surface)',
                            border: '1px solid var(--line)',
                            borderRadius: 8,
                            fontSize: 12,
                        }}
                    />
                    <Legend iconType="circle" wrapperStyle={{ fontSize: 12 }} />
                    <Bar
                        dataKey="Bookings"
                        fill="#d91d2e"
                        fillOpacity={0.25}
                        radius={[4, 4, 0, 0]}
                        maxBarSize={28}
                    />
                    <Line
                        dataKey="Tickets issued"
                        stroke="#d91d2e"
                        strokeWidth={2}
                        dot={{ r: 2.5 }}
                    />
                </ComposedChart>
            </ResponsiveContainer>
        </div>
    );
}
