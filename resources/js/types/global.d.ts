import type { Auth } from '@/types/auth';

// Teaches TypeScript about an extra HTML attribute React does not know by default.
declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

// Describes the props Laravel shares with EVERY Inertia page, so usePage() is typed.
declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            unreadNotifications: number;
            [key: string]: unknown;
        };
    }
}
