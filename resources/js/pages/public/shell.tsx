/** Header and footer shared by all public pages. */
import { Link, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    Facebook,
    Instagram,
    Linkedin,
    Mail,
    MapPin,
    Menu,
    Phone,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Logo, ThemeToggle } from '@/components/aet/ui';
import { buttonClasses } from '@/components/ui/button';
import { cn } from '@/lib/utils';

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
    const [more, setMore] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const signedIn = Boolean(usePage().props.auth.user);
    const social = [
        { url: content?.facebook_url, icon: Facebook, label: 'Facebook' },
        { url: content?.instagram_url, icon: Instagram, label: 'Instagram' },
        { url: content?.linkedin_url, icon: Linkedin, label: 'LinkedIn' },
    ];

    // The header gains a border and shadow once the page is scrolled.
    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 8);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });

        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    const login = (
        <Link
            href={signedIn ? '/dashboard' : '/login'}
            className={buttonClasses(
                'default',
                'default',
                'rounded-full px-5 shadow-md shadow-brand/25',
            )}
        >
            {signedIn ? 'Dashboard' : 'Agency Login'}
        </Link>
    );

    return (
        <div className="flex min-h-screen flex-col">
            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2"
            >
                Skip to content
            </a>
            <header
                className={cn(
                    'sticky top-0 z-40 border-b bg-surface/85 backdrop-blur-xl transition-shadow',
                    scrolled ? 'border-line shadow-sm' : 'border-transparent',
                )}
            >
                <div className="mx-auto flex h-[72px] max-w-7xl items-center gap-4 px-4 sm:px-6">
                    <Link href="/" aria-label="ATAFlights home">
                        <Logo />
                    </Link>
                    <nav
                        aria-label="Website"
                        className="ml-auto hidden items-center gap-1 text-sm font-semibold lg:flex"
                    >
                        {/* Only two links stay visible; everything else is tucked into "More". */}
                        {links.slice(0, 2).map(([label, href]) => (
                            <a
                                key={label}
                                href={href}
                                className="rounded-full px-3.5 py-2 text-ink/75 transition-colors hover:bg-brand-soft hover:text-brand"
                            >
                                {label}
                            </a>
                        ))}
                        <div
                            className="relative"
                            onBlur={(e) =>
                                !e.currentTarget.contains(e.relatedTarget) &&
                                setMore(false)
                            }
                        >
                            <button
                                type="button"
                                aria-expanded={more}
                                onClick={() => setMore(!more)}
                                className="flex cursor-pointer items-center gap-1 rounded-full px-3.5 py-2 text-ink/75 transition-colors hover:bg-brand-soft hover:text-brand"
                            >
                                More{' '}
                                <ChevronDown className="size-4" aria-hidden />
                            </button>
                            {more && (
                                <div className="absolute right-0 mt-2 w-52 rounded-2xl border border-line bg-surface p-2 shadow-2xl shadow-slate-900/10">
                                    {links.slice(2).map(([label, href]) => (
                                        <a
                                            key={label}
                                            href={href}
                                            onClick={() => setMore(false)}
                                            className="block rounded-xl px-3 py-2 hover:bg-brand-soft hover:text-brand"
                                        >
                                            {label}
                                        </a>
                                    ))}
                                </div>
                            )}
                        </div>
                    </nav>
                    <div className="ml-auto flex items-center gap-2 lg:ml-3">
                        <ThemeToggle />
                        <span className="hidden sm:block">{login}</span>
                        <button
                            type="button"
                            className="cursor-pointer rounded-lg p-2 hover:bg-slate-500/10 lg:hidden"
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
                        className="space-y-1 border-t border-line bg-surface p-4 lg:hidden"
                    >
                        {links.map(([label, href]) => (
                            <a
                                key={label}
                                href={href}
                                onClick={() => setOpen(false)}
                                className="block rounded-lg px-3 py-2.5 text-sm font-semibold hover:bg-brand-soft hover:text-brand"
                            >
                                {label}
                            </a>
                        ))}
                        <div className="pt-2">{login}</div>
                    </nav>
                )}
            </header>

            <main id="main" className="flex-1">
                {children}
            </main>

            <footer className="relative border-t border-blue-100 bg-[#eef5ff] text-sm text-slate-600">
                <div
                    aria-hidden
                    className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[#60a5fa] via-brand to-[#60a5fa]"
                />
                <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:grid-cols-[1.4fr_1fr_1fr_1.2fr]">
                    <div className="space-y-4">
                        <Logo />
                        <p className="max-w-xs text-slate-500">
                            A B2B flight booking platform for professional
                            travel agencies, operated by Afghan Travel Agency
                            (ATA).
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
                                        className="rounded-full bg-white p-2.5 text-brand shadow-sm transition-colors hover:bg-brand hover:text-white"
                                    >
                                        <Icon className="size-4" />
                                    </a>
                                ) : (
                                    <span
                                        key={label}
                                        title={`${label}: not set yet`}
                                        className="rounded-full bg-white/60 p-2.5 text-slate-400"
                                    >
                                        <Icon className="size-4" />
                                    </span>
                                ),
                            )}
                        </div>
                    </div>
                    <div>
                        <h2 className="mb-4 font-display font-bold text-ink">
                            Quick links
                        </h2>
                        <ul className="space-y-2.5">
                            {links.map(([label, href]) => (
                                <li key={label}>
                                    <a
                                        href={href}
                                        className="transition-colors hover:text-brand"
                                    >
                                        {label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div>
                        <h2 className="mb-4 font-display font-bold text-ink">
                            Services
                        </h2>
                        <ul className="space-y-2.5">
                            <li>Flight search</li>
                            <li>Agency partnerships</li>
                            <li>Reservation management</li>
                            <li>Cancellation and refunds</li>
                        </ul>
                    </div>
                    <div>
                        <h2 className="mb-4 font-display font-bold text-ink">
                            Contact
                        </h2>
                        <ul className="space-y-3">
                            <li className="flex gap-2.5">
                                <Mail className="mt-0.5 size-4 shrink-0 text-brand" />{' '}
                                {content?.contact_email ?? 'See the home page'}
                            </li>
                            {content && (
                                <li className="flex gap-2.5">
                                    <Phone className="mt-0.5 size-4 shrink-0 text-brand" />{' '}
                                    {content.contact_phone}
                                </li>
                            )}
                            {content && (
                                <li className="flex gap-2.5">
                                    <MapPin className="mt-0.5 size-4 shrink-0 text-brand" />{' '}
                                    {content.contact_address}
                                </li>
                            )}
                        </ul>
                    </div>
                </div>
                <div className="border-t border-blue-100">
                    <div className="mx-auto flex max-w-7xl flex-wrap justify-between gap-2 px-4 py-5 text-xs text-slate-500 sm:px-6">
                        <span>
                            © {new Date().getFullYear()} ATAFlights, Afghan
                            Travel Agency.
                        </span>
                        <span className="flex gap-5">
                            <Link href="/privacy" className="hover:text-brand">
                                Privacy policy
                            </Link>
                            <Link href="/terms" className="hover:text-brand">
                                Terms and conditions
                            </Link>
                        </span>
                    </div>
                </div>
            </footer>
        </div>
    );
}
