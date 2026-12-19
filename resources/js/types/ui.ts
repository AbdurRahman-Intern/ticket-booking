import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

/** Props for the main app layout: page content plus optional breadcrumbs. */
export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
};

/** Which kind of navigation the app shell uses. */
export type AppVariant = 'header' | 'sidebar';

/** A message to show as a toast: its style (type) and the text. */
export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

/** Props for the auth (login/register) layout. All are optional. */
export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};
