import { Link } from '@inertiajs/react';
import { Check, ChevronLeft, ChevronRight, Eye, Minus } from 'lucide-react';
import { ActionButton } from '@/components/aet/form';
import { CurrencyDisplay, EmptyState, StatusBadge } from '@/components/aet/ui';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { CellValue, Column, Paginated, Row } from '@/types';

function Cell({
    column,
    value,
}: {
    column: Column;
    value: CellValue | undefined;
}) {
    if (value === null || value === undefined || value === '') {
        return column.type === 'image' ? (
            <span className="block size-8 rounded-md bg-slate-500/10" />
        ) : (
            <span className="text-soft">—</span>
        );
    }
    if (typeof value === 'object') return <CurrencyDisplay value={value} />;
    if (column.type === 'status') return <StatusBadge status={String(value)} />;
    if (column.type === 'bool') {
        return value ? (
            <Check className="size-4 text-success" aria-label="Yes" />
        ) : (
            <Minus className="size-4 text-soft" aria-label="No" />
        );
    }
    if (column.type === 'image')
        return (
            <img
                src={`/storage/${value}`}
                alt=""
                loading="lazy"
                className="size-8 rounded-md object-contain"
            />
        );

    return <>{value}</>;
}

export function DataTable({
    columns,
    rows,
    emptyText,
}: {
    columns: Column[];
    rows: Row[];
    emptyText?: string;
}) {
    if (rows.length === 0) {
        return (
            <EmptyState
                title="Nothing here yet"
                text={
                    emptyText ??
                    'Records will appear here as soon as they exist.'
                }
            />
        );
    }
    const hasActions = rows.some((r) => r.href || r.actions?.length);

    return (
        <div className="relative overflow-x-auto">
            <table className="w-full text-sm">
                <thead>
                    <tr className="border-b border-line text-left text-xs text-soft">
                        {columns.map((c) => (
                            <th
                                key={c.key}
                                scope="col"
                                className="px-4 py-3 font-semibold whitespace-nowrap"
                            >
                                {c.label}
                            </th>
                        ))}
                        {hasActions && (
                            <th scope="col" className="px-4 py-3">
                                <span className="sr-only">Actions</span>
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr
                            key={row.id}
                            className="border-b border-line last:border-0 hover:bg-slate-500/5"
                        >
                            {columns.map((c) => (
                                <td
                                    key={c.key}
                                    className="max-w-72 px-4 py-3 align-middle break-words"
                                >
                                    <Cell column={c} value={row.cells[c.key]} />
                                </td>
                            ))}
                            {hasActions && (
                                <td className="px-4 py-2">
                                    <div className="flex justify-end gap-2">
                                        {row.href && (
                                            <Link
                                                href={row.href}
                                                className={buttonClasses(
                                                    'ghost',
                                                    'sm',
                                                )}
                                            >
                                                <Eye aria-hidden /> View
                                            </Link>
                                        )}
                                        {row.actions?.map((a) => (
                                            <ActionButton
                                                key={a.label}
                                                action={a}
                                                size="sm"
                                            />
                                        ))}
                                    </div>
                                </td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function Pagination({ page }: { page: Paginated }) {
    if (page.last_page <= 1) return null;

    return (
        <nav
            aria-label="Pagination"
            className="flex items-center justify-between gap-4 border-t border-line px-4 py-3 text-sm text-soft"
        >
            <span>
                Page {page.current_page} of {page.last_page} · {page.total}{' '}
                records
            </span>
            <span className="flex gap-2">
                {page.prev_page_url && (
                    <Link
                        href={page.prev_page_url}
                        className={buttonClasses('outline', 'sm')}
                    >
                        <ChevronLeft /> Previous
                    </Link>
                )}
                {page.next_page_url && (
                    <Link
                        href={page.next_page_url}
                        className={buttonClasses('outline', 'sm')}
                    >
                        Next <ChevronRight />
                    </Link>
                )}
            </span>
        </nav>
    );
}

export function TableCard({
    columns,
    page,
}: {
    columns: Column[];
    page: Paginated;
}) {
    return (
        <Card className="overflow-hidden">
            <DataTable columns={columns} rows={page.data} />
            <Pagination page={page} />
        </Card>
    );
}
