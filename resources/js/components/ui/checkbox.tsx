import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** A native checkbox: accessible and keyboard friendly without any library. */
export function Checkbox({
    className,
    ...props
}: Omit<ComponentProps<'input'>, 'type'>) {
    return (
        <input
            type="checkbox"
            className={cn(
                'size-4 cursor-pointer rounded border-line accent-brand',
                className,
            )}
            {...props}
        />
    );
}
