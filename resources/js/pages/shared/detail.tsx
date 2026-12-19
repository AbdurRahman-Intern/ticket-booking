import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { ActionButton } from '@/components/aet/form';
import { DataTable } from '@/components/aet/table';
import { CurrencyDisplay, PageHeader } from '@/components/aet/ui';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { ActionDef, Column, MoneyValue, Row } from '@/types';

// Data from Laravel. `sections` are cards with label/value lines, `tables` are extra tables
// (for example payments), `actions` are buttons the server says this user may use,
// and `attachment` is an optional uploaded file (for example a payment receipt).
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

/**
 * Generic "show one record" page used by many modules.
 * Everything shown comes from the server, so this one component serves many resources.
 */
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
            {/* Sets the browser tab title. */}
            <Head title={title} />
            {/*
               Page header with status badge and action buttons. The server only sends actions the user may
               perform (this only hides buttons; Laravel checks permission again when the button is used).
            */}
            <PageHeader title={title} status={status}>
                {actions.map((a) => (
                    <ActionButton key={a.label} action={a} />
                ))}
            </PageHeader>
            {/* Cards in two columns on large screens. */}
            <div className="grid gap-4 lg:grid-cols-2">
                {/* One card per section. */}
                {sections.map((section) => (
                    <Card key={section.title} className="p-5">
                        <h2 className="mb-3 text-sm font-semibold">
                            {section.title}
                        </h2>
                        <dl className="divide-y divide-line text-sm">
                            {/*
                               One label/value row. Empty values show a dash; objects are money values and are formatted
                               by CurrencyDisplay (integer minor units, no floating point); anything else is shown as text.
                            */}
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
                {/* File card, only when the record has an uploaded file. */}
                {attachment && (
                    <Card className="space-y-3 p-5">
                        <h2 className="text-sm font-semibold">
                            {attachment.label}
                        </h2>
                        {/* Image preview, only when the file is an image. */}
                        {attachment.isImage && (
                            <img
                                src={attachment.url}
                                alt={attachment.label}
                                className="max-h-96 w-full rounded-lg border border-line object-contain"
                            />
                        )}
                        {/* Opens the file in a new tab. */}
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
            {/* Extra tables below the cards, one card each. */}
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
