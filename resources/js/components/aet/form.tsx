/**
 * Forms: basic fields plus a form generated from the field list a controller sends,
 * and the action buttons (link, confirm dialog or form dialog).
 */
import { Link, router, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useId, useState } from 'react';
import type { ComponentProps, FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button, buttonClasses } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { fieldClasses, Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { ActionDef, FieldDef, Option } from '@/types';

export function Select({
    options,
    placeholder,
    className,
    ...props
}: ComponentProps<'select'> & { options: Option[]; placeholder?: string }) {
    return (
        <select className={cn(fieldClasses, 'h-10', className)} {...props}>
            {placeholder !== undefined && (
                <option value="">{placeholder}</option>
            )}
            {options.map((o) => (
                <option key={o.value} value={o.value}>
                    {o.label}
                </option>
            ))}
        </select>
    );
}

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
    return (
        <textarea
            rows={4}
            className={cn(fieldClasses, 'py-2', className)}
            {...props}
        />
    );
}

export function RadioGroup({
    name,
    value,
    options,
    onChange,
}: {
    name: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <div
            role="radiogroup"
            className="inline-flex flex-wrap gap-1 rounded-lg bg-slate-500/10 p-1"
        >
            {options.map((o) => (
                <label
                    key={o.value}
                    className={cn(
                        'cursor-pointer rounded-md px-3 py-1.5 text-sm font-medium has-focus-visible:ring-2 has-focus-visible:ring-brand',
                        value === o.value
                            ? 'bg-surface shadow-xs'
                            : 'text-soft',
                    )}
                >
                    <input
                        type="radio"
                        name={name}
                        className="sr-only"
                        checked={value === o.value}
                        onChange={() => onChange(o.value)}
                    />
                    {o.label}
                </label>
            ))}
        </div>
    );
}

export function FileUpload({
    id,
    onChange,
    accept,
}: {
    id: string;
    onChange: (file: File | null) => void;
    accept?: string;
}) {
    const [name, setName] = useState('');

    return (
        <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed border-line p-3 text-sm text-soft hover:border-brand has-focus-visible:ring-2 has-focus-visible:ring-brand">
            <Upload className="size-4" aria-hidden />
            <span className="truncate">{name || 'Choose a file'}</span>
            <input
                id={id}
                type="file"
                accept={
                    accept ?? 'image/png,image/jpeg,image/webp,application/pdf'
                }
                className="sr-only"
                onChange={(e) => {
                    const file = e.target.files?.[0] ?? null;
                    setName(file?.name ?? '');
                    onChange(file);
                }}
            />
        </label>
    );
}

export function Field({
    label,
    error,
    help,
    htmlFor,
    children,
    className,
}: {
    label: string;
    error?: string;
    help?: string | null;
    htmlFor?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('space-y-1.5', className)}>
            <label htmlFor={htmlFor} className="block text-sm font-medium">
                {label}
            </label>
            {children}
            {help && <p className="text-xs text-soft">{help}</p>}
            <InputError message={error} />
        </div>
    );
}

type FormValue = string | boolean | string[] | File | null;

function initialValue(field: FieldDef): FormValue {
    if (field.type === 'checkbox') return Boolean(field.default);
    if (field.type === 'checkboxes')
        return Array.isArray(field.default) ? field.default : [];
    if (field.type === 'file') return null;

    return field.default === null || field.default === undefined
        ? ''
        : String(field.default);
}

export function DynamicForm({
    url,
    fields,
    submitLabel,
    onDone,
}: {
    url: string;
    fields: FieldDef[];
    submitLabel: string;
    onDone: () => void;
}) {
    const prefix = useId();
    const form = useForm<Record<string, FormValue>>(
        Object.fromEntries(fields.map((f) => [f.name, initialValue(f)])),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Files are sent as multipart automatically by Inertia.
        form.post(url, {
            preserveScroll: true,
            onSuccess: (page) => {
                // A business error comes back as an error toast: keep the dialog open then.
                const flash = page.flash as
                    | { toast?: { type: string } }
                    | undefined;
                if (flash?.toast?.type !== 'error') onDone();
            },
        });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            {fields.map((field) => {
                if (field.type === 'hidden') return null;
                const id = `${prefix}-${field.name}`;
                const value = form.data[field.name];
                const error = form.errors[field.name];
                const set = (next: FormValue) => form.setData(field.name, next);

                if (field.type === 'checkbox') {
                    return (
                        <label
                            key={field.name}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={Boolean(value)}
                                onChange={(e) => set(e.target.checked)}
                            />
                            {field.label}
                        </label>
                    );
                }

                if (field.type === 'checkboxes') {
                    const selected = value as string[];

                    return (
                        <fieldset key={field.name} className="space-y-2">
                            <legend className="text-sm font-medium">
                                {field.label}
                            </legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {field.options?.map((o) => (
                                    <label
                                        key={o.value}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={selected.includes(o.value)}
                                            onChange={(e) =>
                                                set(
                                                    e.target.checked
                                                        ? [...selected, o.value]
                                                        : selected.filter(
                                                              (v) =>
                                                                  v !== o.value,
                                                          ),
                                                )
                                            }
                                        />
                                        {o.label}
                                    </label>
                                ))}
                            </div>
                            <InputError message={error} />
                        </fieldset>
                    );
                }

                return (
                    <Field
                        key={field.name}
                        label={field.label}
                        htmlFor={id}
                        error={error}
                        help={field.help}
                    >
                        {field.type === 'select' ? (
                            <Select
                                id={id}
                                options={field.options ?? []}
                                placeholder="Select…"
                                value={value as string}
                                required={field.required}
                                onChange={(e) => set(e.target.value)}
                            />
                        ) : field.type === 'textarea' ? (
                            <Textarea
                                id={id}
                                value={value as string}
                                required={field.required}
                                onChange={(e) => set(e.target.value)}
                            />
                        ) : field.type === 'file' ? (
                            <FileUpload id={id} onChange={set} />
                        ) : (
                            <Input
                                id={id}
                                type={field.type}
                                value={value as string}
                                required={field.required}
                                autoComplete={
                                    field.type === 'password'
                                        ? 'new-password'
                                        : undefined
                                }
                                onChange={(e) => set(e.target.value)}
                            />
                        )}
                    </Field>
                );
            })}
            <DialogFooter>
                <Button type="button" variant="outline" onClick={onDone}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />} {submitLabel}
                </Button>
            </DialogFooter>
        </form>
    );
}

export function ConfirmDialog({
    open,
    title,
    message,
    destructive,
    onConfirm,
    onClose,
}: {
    open: boolean;
    title: string;
    message: string;
    destructive?: boolean;
    onConfirm: () => void;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{message}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={onConfirm}
                    >
                        Confirm
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function ActionButton({
    action,
    size = 'default',
}: {
    action: ActionDef;
    size?: 'default' | 'sm';
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);

    if (action.method === 'get') {
        return (
            <Link
                href={action.url}
                className={buttonClasses(action.variant, size)}
            >
                {action.label}
            </Link>
        );
    }

    const post = () => {
        setOpen(false);
        router.post(
            action.url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };
    const hasForm = action.fields.length > 0;

    return (
        <>
            <Button
                variant={action.variant}
                size={size}
                disabled={busy}
                onClick={() =>
                    hasForm || action.confirm ? setOpen(true) : post()
                }
            >
                {busy && <Spinner />} {action.label}
            </Button>
            {hasForm ? (
                <Dialog open={open} onOpenChange={setOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{action.label}</DialogTitle>
                        </DialogHeader>
                        <DynamicForm
                            url={action.url}
                            fields={action.fields}
                            submitLabel={action.label}
                            onDone={() => setOpen(false)}
                        />
                    </DialogContent>
                </Dialog>
            ) : (
                <ConfirmDialog
                    open={open}
                    title={action.label}
                    message={action.confirm ?? ''}
                    destructive={action.variant === 'destructive'}
                    onConfirm={post}
                    onClose={() => setOpen(false)}
                />
            )}
        </>
    );
}
