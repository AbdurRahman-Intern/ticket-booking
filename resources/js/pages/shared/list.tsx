/** Generic list screen. The controller describes columns, rows, filters and buttons. */
import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionButton, Field, Select } from '@/components/aet/form';
import { TableCard } from '@/components/aet/table';
import { PageHeader, Tabs, WalletCard } from '@/components/aet/ui';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import type { ActionDef, Column, FieldDef, Paginated } from '@/types';

type Props = {
    title: string;
    description?: string | null;
    columns: Column[];
    rows: Paginated;
    actions?: ActionDef[];
    filters?: FieldDef[];
    values?: Record<string, string>;
    tabs?: { label: string; url: string; active: boolean }[];
    wallet?: { available: number; reserved: number; currency: string } | null;
};

export function Filters({
    filters,
    values,
    url,
}: {
    filters: FieldDef[];
    values: Record<string, unknown>;
    url?: string;
}) {
    const [data, setData] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            filters.map((f) => [
                f.name,
                typeof values[f.name] === 'string' ||
                typeof values[f.name] === 'number'
                    ? String(values[f.name])
                    : '',
            ]),
        ),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const query = Object.fromEntries(
            Object.entries(data).filter(([, v]) => v !== ''),
        );
        router.get(url ?? window.location.pathname, query, {
            preserveState: true,
        });
    };

    return (
        <Card className="no-print p-4">
            <form
                onSubmit={submit}
                className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
                {filters.map((f) => (
                    <Field
                        key={f.name}
                        label={f.label}
                        htmlFor={`filter-${f.name}`}
                    >
                        {f.type === 'select' ? (
                            <Select
                                id={`filter-${f.name}`}
                                options={f.options ?? []}
                                placeholder="All"
                                value={data[f.name]}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        [f.name]: e.target.value,
                                    })
                                }
                            />
                        ) : (
                            <Input
                                id={`filter-${f.name}`}
                                type={f.type === 'date' ? 'date' : 'search'}
                                value={data[f.name]}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        [f.name]: e.target.value,
                                    })
                                }
                            />
                        )}
                    </Field>
                ))}
                <Button type="submit" variant="secondary">
                    <Search /> Apply filters
                </Button>
            </form>
        </Card>
    );
}

export default function List({
    title,
    description,
    columns,
    rows,
    actions = [],
    filters,
    values = {},
    tabs,
    wallet,
}: Props) {
    return (
        <>
            <Head title={title} />
            <PageHeader title={title} description={description}>
                {actions.map((a) => (
                    <ActionButton key={a.label} action={a} />
                ))}
            </PageHeader>
            {wallet && <WalletCard {...wallet} />}
            {tabs && <Tabs tabs={tabs} />}
            {/* key: reset local filter state when moving to another list. */}
            {filters && (
                <Filters key={title} filters={filters} values={values} />
            )}
            <TableCard columns={columns} page={rows} />
        </>
    );
}
