import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Joins class names. clsx handles conditions/arrays; twMerge removes conflicting Tailwind classes. */
export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** Inertia links can be a string or an object ({ url, method }); this always returns the URL string. */
export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}
