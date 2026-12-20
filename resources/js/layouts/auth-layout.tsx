import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PlacePhoto } from '@/components/aet/photos';
import { SkyBackdrop } from '@/components/aet/sky';
import { Logo, ThemeToggle } from '@/components/aet/ui';

/**
 * Wrapper for all logged-out pages (login, reset password, 2FA...).
 * Props: `title` and `description` are the heading text, `children` is the page content.
 * Two columns on large screens: a decorative sky panel and the form column.
 */
export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: ReactNode;
}) {
    // Read the shared Inertia props. `flash.toast` holds a one-time message from Laravel
    // (for example an error after a redirect). It is optional, so we use `?.` below.
    const { flash } = usePage() as { flash?: { toast?: { message: string } } };

    return (
        <div className="grid min-h-screen lg:grid-cols-2">
            {/* Left panel: a light sky scene with an aircraft (hidden on small screens). */}
            <div className="relative hidden overflow-hidden p-12 lg:flex lg:flex-col lg:justify-between">
                <SkyBackdrop />
                <Link href="/">
                    <Logo />
                </Link>
                <div className="space-y-6">
                    {/* A photo is the visual centre of the panel. */}
                    <PlacePhoto
                        name="citadel"
                        className="mx-auto aspect-[16/9] w-full max-w-md"
                    />
                    <div className="max-w-md space-y-3">
                        <p className="font-display text-3xl font-extrabold tracking-tight text-ink">
                            One workspace for your agency's flights and funds.
                        </p>
                        <p className="text-soft">
                            Accounts are created by ATAFlights or by your agency
                            administrator.
                        </p>
                    </div>
                </div>
                <p className="text-xs text-soft">Afghan Travel Agency</p>
            </div>
            {/* Right column: theme toggle, title, flash error and the actual page (`children`). */}
            <div className="relative flex items-center justify-center bg-surface p-6">
                <ThemeToggle className="absolute top-4 right-4" />
                <div className="w-full max-w-sm space-y-6">
                    {/* Small-screen logo (the left panel with the big logo is hidden below the lg breakpoint). */}
                    <Link href="/" className="inline-block lg:hidden">
                        <Logo />
                    </Link>
                    <div className="space-y-1">
                        <h1 className="text-2xl font-bold tracking-tight">
                            {title}
                        </h1>
                        <p className="text-sm text-soft">{description}</p>
                    </div>
                    {/* Red error message, only shown when Laravel flashed a toast message. */}
                    {flash?.toast && (
                        <p role="alert" className="text-sm text-red-600">
                            {flash.toast.message}
                        </p>
                    )}
                    {/* The page itself (login form, etc.) is inserted here. */}
                    {children}
                </div>
            </div>
        </div>
    );
}
