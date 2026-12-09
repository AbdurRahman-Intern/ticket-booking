import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { ActionButton } from '@/components/aet/form';
import { DataTable } from '@/components/aet/table';
import { CurrencyDisplay, PageHeader } from '@/components/aet/ui';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { ActionDef, Column, MoneyValue, Row } from '@/types';

type Props = {
    title: string;
    status?: string;
    actions?: ActionDef[];
    sections: {
        title: string;
        items: {
            label: string;
            value: string | number | MoneyValue | null;
            type?: string;
        }[];
    }[];
    tables?: { title: string; columns: Column[]; rows: Row[] }[];
    attachment?: { url: string; label: string; isImage: boolean };
};

export default function Detail({
    title,
    status,
    actions = [],
    sections,
    tables = [],
    attachment,
}: Props) {
    return (
        <>
            <Head title={title} />
            <PageHeader title={title} status={status}>
                {actions.map((a) => (
                    <ActionButton key={a.label} action={a} />
                ))}
            </PageHeader>
            <div className="grid gap-4 lg:grid-cols-2">
                {sections.map((section) => (
                    <Card key={section.title} className="p-5">
                        <h2 className="mb-3 text-sm font-semibold">
                            {section.title}
                        </h2>
                        <dl className="divide-y divide-line text-sm">
                            {section.items.map((i) => (
                                <div
                                    key={i.label}
                                    className="flex justify-between gap-6 py-2"
                                >
                                    <dt className="text-soft">{i.label}</dt>
                                    <dd className="text-right font-medium break-all">
                                        {i.value === null || i.value === '' ? (
                                            '—'
                                        ) : typeof i.value === 'object' ? (
                                            <CurrencyDisplay value={i.value} />
                                        ) : (
                                            i.value
                                        )}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Card>
                ))}
                {attachment && (
                    <Card className="space-y-3 p-5">
                        <h2 className="text-sm font-semibold">
                            {attachment.label}
                        </h2>
                        {attachment.isImage && (
                            <img
                                src={attachment.url}
                                alt={attachment.label}
                                className="max-h-96 w-full rounded-lg border border-line object-contain"
                            />
                        )}
                        <a
                            href={attachment.url}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline', 'sm')}
                        >
                            <FileText /> Open file
                        </a>
                    </Card>
                )}
            </div>
            {tables.map((table) => (
                <Card key={table.title} className="overflow-hidden">
                    <h2 className="border-b border-line p-4 text-sm font-semibold">
                        {table.title}
                    </h2>
                    <DataTable columns={table.columns} rows={table.rows} />
                </Card>
            ))}
        </>
    );
}
