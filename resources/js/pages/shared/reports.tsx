import { Head } from "@inertiajs/react";
import { Download, Printer } from "lucide-react";
import ChartCard from "@/components/aet/charts";
import { DataTable } from "@/components/aet/table";
import { PageHeader } from "@/components/aet/ui";
import { Button, buttonClasses } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { humanize } from "@/lib/format";
import { Filters } from "@/pages/shared/list";
import type { CellValue, Column, FieldDef } from "@/types";

type Props = {
    columns: Column[];
    rows: Record<string, CellValue>[];
    filters: FieldDef[];
    values: Record<string, string | number | null>;
    exportUrl: string;
};

export default function Reports({
    columns,
    rows,
    filters,
    values,
    exportUrl,
}: Props) {
    const title = `${humanize(String(values.type))} report`;
    // Chart the first money column of grouped reports.
    const money = columns.find((c) => c.type === "money");
    const grouped = ["sales", "agencies", "airlines", "revenue"].includes(
        String(values.type),
    );
    const chart =
        grouped && money && rows.length > 0
            ? {
                  title: money.label,
                  money: true,
                  currency: String(values.currency),
                  data: rows.slice(0, 31).map((r) => ({
                      label:
                          typeof r.label === "string" ||
                          typeof r.label === "number"
                              ? String(r.label)
                              : "",

                      value: (r[money.key] as { amount: number }).amount,
                  })),
              }
            : null;

    return (
        <>
            <Head title={title} />
            <PageHeader
                title={title}
                description={`${values.from} to ${values.to} · ${values.currency}`}
            >
                <a href={exportUrl} className={buttonClasses("outline")}>
                    <Download /> Export CSV (Excel)
                </a>
                <Button variant="outline" onClick={() => window.print()}>
                    <Printer /> Print or save as PDF
                </Button>
            </PageHeader>
            <Filters
                key={String(values.type)}
                filters={filters}
                values={values}
                url="/reports"
            />
            {chart && <ChartCard chart={chart} />}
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
