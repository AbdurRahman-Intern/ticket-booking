import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** Shared look for text inputs, selects and textareas. */
export const fieldClasses =
    'w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand/20 focus:outline-none disabled:opacity-60 aria-invalid:border-red-500';

export function Input({ className, ...props }: ComponentProps<'input'>) {
    return <input className={cn(fieldClasses, 'h-10', className)} {...props} />;
}
