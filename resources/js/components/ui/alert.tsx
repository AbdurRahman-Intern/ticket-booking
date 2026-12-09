import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export function Alert({
    className,
    variant = 'default',
    ...props
}: ComponentProps<'div'> & { variant?: 'default' | 'destructive' }) {
    return (
        <div
            role="alert"
            className={cn(
                'flex flex-wrap items-start gap-2 rounded-lg border border-line p-4 text-sm [&>svg]:size-4',
                variant === 'destructive' && 'border-red-300 text-red-600',
                className,
            )}
            {...props}
        />
    );
}
export function AlertTitle({ className, ...props }: ComponentProps<'div'>) {
    return <div className={cn('font-semibold', className)} {...props} />;
}
export function AlertDescription({
    className,
    ...props
}: ComponentProps<'div'>) {
    return <div className={cn('w-full text-sm', className)} {...props} />;
}
