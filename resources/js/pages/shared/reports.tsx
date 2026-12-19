import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import ChartCard from '@/components/aet/charts';
import { DataTable } from '@/components/aet/table';
import { PageHeader } from '@/components/aet/ui';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { humanize } from '@/lib/format';
import { Filters } from '@/pages/shared/list';
import type { CellValue, Column, FieldDef } from '@/types';

// Data sent by Laravel. `columns` describe the table, `rows` are the data, `filters` describe the
// filter form fields, `values` are the currently chosen filter values (type, from, to, currency),
// and `exportUrl` is the backend URL that downloads the report as CSV.
type Props = {
    columns: Column[];
    rows: Record<string, CellValue>[];
    filters: FieldDef[];
    values: Record<string, string | number | null>;
    exportUrl: string;
};

/**
 * Generic report page used by several report types (sales, agencies, airlines, revenue...).
 * Shows filters, an optional chart, and a table. Money cells come as integer minor units.
 */
export default function Reports({
    columns,
    rows,
    filters,
    values,
    exportUrl,
}: Props) {
    // Build the page title from the report type, for example "Sales report".
    const title = `${humanize(String(values.type))} report`;
    // Chart the first money column of grouped reports.
    const money = columns.find((c) => c.type === 'money');
    // Only these report types are grouped totals that make sense as a chart.
    const grouped = ['sales', 'agencies', 'airlines', 'revenue'].includes(
        String(values.type),
    );
    // Build chart data only for grouped reports that have a money column and at least one row.
    // Otherwise `chart` is null and no chart is drawn.
    const chart =
        grouped && money && rows.length > 0
            ? {
                  title: money.label,
                  money: true,
                  currency: String(values.currency),
                  // Use at most the first 31 rows (about one month of days) so the chart stays readable.
                  data: rows.slice(0, 31).map((r) => ({
                      label:
                          typeof r.label === 'string' ||
                          typeof r.label === 'number'
                              ? String(r.label)
                              : '',

                      // `amount` is an integer in minor units (no decimals); the chart formats it with the currency.
                      value: (r[money.key] as { amount: number }).amount,
                  })),
              }
            : null;

    return (
        <>
            {/* Sets the browser tab title. */}
            <Head title={title} />
            {/* Header with two buttons: CSV export (a normal link to the server) and print (browser print dialog). */}
            <PageHeader
                title={title}
                description={`${values.from} to ${values.to} · ${values.currency}`}
            >
                <a href={exportUrl} className={buttonClasses('outline')}>
                    <Download /> Export CSV (Excel)
                </a>
                <Button variant="outline" onClick={() => window.print()}>
                    <Printer /> Print or save as PDF
                </Button>
            </PageHeader>
            {/*
               Filter form. `key` changes with the report type so the form resets when the type changes.
               Submitting it reloads /reports with the filters in the URL.
            */}
            <Filters
                key={String(values.type)}
                filters={filters}
                values={values}
                url="/reports"
            />
            {/* Chart, only when `chart` is not null. */}
            {chart && <ChartCard chart={chart} />}
            {/* Table of results. Each row gets its index as `id` because report rows have no database id. */}
            <Card className="overflow-hidden">
                <DataTable
                    columns={columns}
                    rows={rows.map((cells, id) => ({ id, cells }))}
                    emptyText="No records match these filters."
                />
            </Card>
        </>
    );
}
