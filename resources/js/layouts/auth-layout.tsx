import { Link, usePage } from '@inertiajs/react';
import { Plane } from 'lucide-react';
import type { ReactNode } from 'react';
import { Logo, ThemeToggle } from '@/components/aet/ui';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: ReactNode;
}) {
    const { flash } = usePage() as { flash?: { toast?: { message: string } } };

    return (
        <div className="grid min-h-screen lg:grid-cols-2">
            <div className="relative hidden overflow-hidden bg-navy p-12 text-white lg:flex lg:flex-col lg:justify-between">
                <Link href="/">
                    <Logo light />
                </Link>
                <Plane
                    className="absolute top-1/4 -right-16 size-96 -rotate-12 text-white/5"
                    aria-hidden
                />
                <div className="max-w-md space-y-3">
                    <p className="text-3xl font-bold tracking-tight">
                        One workspace for your agency's flights and funds.
                    </p>
                    <p className="text-sky-200">
                        Accounts are created by AET Tickets or by your agency
                        administrator.
                    </p>
                </div>
                <p className="text-xs text-slate-400">
                    Afghan Etimad Travel Agency
                </p>
            </div>
            <div className="relative flex items-center justify-center bg-surface p-6">
                <ThemeToggle className="absolute top-4 right-4" />
                <div className="w-full max-w-sm space-y-6">
                    <Link href="/" className="inline-block lg:hidden">
                        <Logo />
                    </Link>
                    <div className="space-y-1">
                        <h1 className="text-2xl font-bold tracking-tight">
                            {title}
                        </h1>
                        <p className="text-sm text-soft">{description}</p>
                    </div>
                    {flash?.toast && (
                        <p role="alert" className="text-sm text-red-600">
                            {flash.toast.message}
                        </p>
                    )}
                    {children}
                </div>
            </div>
        </div>
    );
}
