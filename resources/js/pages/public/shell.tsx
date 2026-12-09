/** Header and footer shared by all public pages. */
import { Link, usePage } from '@inertiajs/react';
import {
    Facebook,
    Instagram,
    Linkedin,
    Mail,
    MapPin,
    Menu,
    Phone,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Logo, ThemeToggle } from '@/components/aet/ui';
import { buttonClasses } from '@/components/ui/button';

const links = [
    ['Home', '/#home'],
    ['Flight Search', '/#search'],
    ['About Us', '/#about'],
    ['Our Services', '/#services'],
    ['Trusted Partners', '/#partners'],
    ['Contact Us', '/#contact'],
];

export default function PublicShell({
    content,
    children,
}: {
    content?: Record<string, string>;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const signedIn = Boolean(usePage().props.auth.user);
    const social = [
        { url: content?.facebook_url, icon: Facebook, label: 'Facebook' },
        { url: content?.instagram_url, icon: Instagram, label: 'Instagram' },
        { url: content?.linkedin_url, icon: Linkedin, label: 'LinkedIn' },
    ];
    const login = (
        <Link
            href={signedIn ? '/dashboard' : '/login'}
            className={buttonClasses('default', 'sm')}
        >
            {signedIn ? 'Dashboard' : 'Agency Login'}
        </Link>
    );

    return (
        <div className="flex min-h-screen flex-col">
            <header className="sticky top-0 z-40 border-b border-line bg-surface/95 backdrop-blur">
                <div className="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4">
                    <Link href="/">
                        <Logo />
                    </Link>
                    <nav
                        aria-label="Website"
                        className="ml-auto hidden items-center gap-5 text-sm font-medium text-soft lg:flex"
                    >
                        {links.map(([label, href]) => (
                            <a
                                key={label}
                                href={href}
                                className="hover:text-ink"
                            >
                                {label}
                            </a>
                        ))}
                    </nav>
                    <div className="ml-auto flex items-center gap-2 lg:ml-2">
                        <ThemeToggle />
                        <span className="hidden sm:block">{login}</span>
                        <button
                            type="button"
                            className="cursor-pointer p-2 lg:hidden"
                            aria-label="Menu"
                            aria-expanded={open}
                            onClick={() => setOpen(!open)}
                        >
                            {open ? (
                                <X className="size-5" />
                            ) : (
                                <Menu className="size-5" />
                            )}
                        </button>
                    </div>
                </div>
                {open && (
                    <nav
                        aria-label="Website mobile"
                        className="space-y-1 border-t border-line p-4 lg:hidden"
                    >
                        {links.map(([label, href]) => (
                            <a
                                key={label}
                                href={href}
                                onClick={() => setOpen(false)}
                                className="block rounded-md px-3 py-2 text-sm font-medium hover:bg-slate-500/10"
                            >
                                {label}
                            </a>
                        ))}
                        {login}
                    </nav>
                )}
            </header>

            <main className="flex-1">{children}</main>

            <footer className="bg-navy text-sm text-slate-300">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="space-y-3">
                        <Logo light />
                        <p className="text-slate-400">
                            A B2B flight booking platform for professional
                            travel agencies.
                        </p>
                        <div className="flex gap-2">
                            {social.map(({ url, icon: Icon, label }) =>
                                url ? (
                                    <a
                                        key={label}
                                        href={url}
                                        target="_blank"
                                        rel="noreferrer"
                                        aria-label={label}
                                        className="rounded-lg bg-white/10 p-2 hover:bg-white/20"
                                    >
                                        <Icon className="size-4" />
                                    </a>
                                ) : (
                                    <span
                                        key={label}
                                        title={`${label}: not set yet`}
                                        className="rounded-lg bg-white/5 p-2 text-slate-500"
                                    >
                                        <Icon className="size-4" />
                                    </span>
                                ),
                            )}
                        </div>
                    </div>
                    <div>
                        <h2 className="mb-3 font-semibold text-white">
                            Quick links
                        </h2>
                        <ul className="space-y-2">
                            {links.map(([label, href]) => (
                                <li key={label}>
                                    <a href={href} className="hover:text-white">
                                        {label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div>
                        <h2 className="mb-3 font-semibold text-white">
                            Services
                        </h2>
                        <ul className="space-y-2">
                            <li>Flight search</li>
                            <li>Agency partnerships</li>
                            <li>Reservation management</li>
                            <li>Refund assistance</li>
                        </ul>
                    </div>
                    <div>
                        <h2 className="mb-3 font-semibold text-white">
                            Contact
                        </h2>
                        <ul className="space-y-2">
                            <li className="flex gap-2">
                                <Mail className="size-4" />{' '}
                                {content?.contact_email ?? 'See the home page'}
                            </li>
                            {content && (
                                <li className="flex gap-2">
                                    <Phone className="size-4" />{' '}
                                    {content.contact_phone}
                                </li>
                            )}
                            {content && (
                                <li className="flex gap-2">
                                    <MapPin className="size-4" />{' '}
                                    {content.contact_address}
                                </li>
                            )}
                        </ul>
                    </div>
                </div>
                <div className="border-t border-white/10">
                    <div className="mx-auto flex max-w-6xl flex-wrap justify-between gap-2 px-4 py-4 text-xs text-slate-400">
                        <span>
                            © {new Date().getFullYear()} AET Tickets, Afghan
                            Etimad Travel Agency.
                        </span>
                        <span className="flex gap-4">
                            <Link href="/privacy" className="hover:text-white">
                                Privacy policy
                            </Link>
                            <Link href="/terms" className="hover:text-white">
                                Terms and conditions
                            </Link>
                        </span>
                    </div>
                </div>
            </footer>
        </div>
    );
}
