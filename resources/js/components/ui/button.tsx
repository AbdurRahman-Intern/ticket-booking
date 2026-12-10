import { cloneElement, isValidElement } from 'react';
import type { ButtonHTMLAttributes, ReactElement } from 'react';
import { cn } from '@/lib/utils';

const variants = {
    default: 'bg-brand text-white hover:bg-brand-dark shadow-sm',
    secondary:
        'bg-slate-100 text-slate-900 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700',
    outline:
        'border border-line bg-surface text-ink hover:bg-slate-50 dark:hover:bg-slate-800',
    ghost: 'text-ink hover:bg-slate-100 dark:hover:bg-slate-800',
    destructive: 'bg-red-600 text-white hover:bg-red-700',
    link: 'text-brand underline-offset-4 hover:underline',
};
const sizes = {
    default: 'h-10 px-4',
    sm: 'h-8 px-3 text-[13px]',
    lg: 'h-12 px-6 text-base',
    icon: 'size-10',
};

export type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: keyof typeof variants;
    size?: keyof typeof sizes;
    /** Render the single child (for example a <Link>) with the button styles. */
    asChild?: boolean;
};

export function buttonClasses(
    variant: keyof typeof variants = 'default',
    size: keyof typeof sizes = 'default',
    extra?: string,
) {
    return cn(
        'inline-flex cursor-pointer items-center justify-center gap-2 rounded-lg text-sm font-semibold whitespace-nowrap transition-colors',
        'focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50',
        '[&_svg]:size-4 [&_svg]:shrink-0',
        variants[variant],
        sizes[size],
        extra,
    );
}

export function Button({
    variant,
    size,
    className,
    asChild,
    children,
    ...props
}: ButtonProps) {
    const classes = buttonClasses(variant, size, className);

    if (asChild && isValidElement(children)) {
        const child = children as ReactElement<{ className?: string }>;

        return cloneElement(child, {
            ...props,
            className: cn(classes, child.props.className),
        } as object);
    }

    return (
        <button className={classes} {...props}>
            {children}
        </button>
    );
}
