import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Building2,
    CalendarCheck,
    CheckCircle2,
    FileCheck2,
    Fingerprint,
    Globe,
    Handshake,
    Headphones,
    Home as HomeIcon,
    KeyRound,
    Layers,
    Lock,
    Plane,
    ReceiptText,
    RotateCcw,
    ScrollText,
    ShieldCheck,
    Tags,
    Wallet,
    Zap,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import FlightSearchForm from '@/components/aet/flight-search';
import {
    AirplaneWindow,
    Cloud,
    Jetliner,
    SkyBackdrop,
} from '@/components/aet/sky';
import { Field, RadioGroup, Textarea } from '@/components/aet/form';
import { Button, buttonClasses } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import PublicShell from '@/pages/public/shell';

type Partner = {
    name: string;
    logo_path: string | null;
    city: string;
    country: string;
    website: string | null;
};
type Card = [LucideIcon, string, string];

const services: Card[] = [
    [
        Layers,
        'Multi-airline flight search',
        'Compare options from connected providers in one place.',
    ],
    [
        Globe,
        'International flight booking',
        'Reservations for routes across borders.',
    ],
    [
        HomeIcon,
        'Domestic flight booking',
        'Routes between cities in Afghanistan.',
    ],
    [
        Handshake,
        'Travel agency partnerships',
        'A dedicated workspace and wallet for each partner.',
    ],
    [
        ShieldCheck,
        'Secure ticket issuance',
        'Permission-controlled issuing with a full audit trail.',
    ],
    [
        CalendarCheck,
        'Reservation management',
        'Follow every booking from reservation to ticket.',
    ],
    [
        RotateCcw,
        'Cancellation and refunds',
        'Request and track refunds online.',
    ],
    [
        Headphones,
        'Customer support',
        'Our team helps partner agencies directly.',
    ],
];

const reasons: Card[] = [
    [
        Layers,
        'Ready for multiple airlines',
        'Airline integrations are added as commercial agreements are completed.',
    ],
    [Tags, 'Competitive pricing', 'Compare fares before you choose.'],
    [
        ShieldCheck,
        'Secure booking system',
        'Two-factor sign-in, passkeys and isolated agency data.',
    ],
    [Zap, 'Fast flight search', 'Results appear as each provider answers.'],
    [
        Building2,
        'Professional agency network',
        'Accounts are approved by the platform owner.',
    ],
    [
        ReceiptText,
        'Transparent service fees',
        'The fee is shown before you confirm.',
    ],
    [
        BadgeCheck,
        'Reliable ticket management',
        'Clear statuses and protection against duplicate charges.',
    ],
    [Headphones, 'Dedicated support', 'A direct line for partner agencies.'],
];

const trust: [LucideIcon, string][] = [
    [Lock, 'Two-factor sign-in'],
    [Fingerprint, 'Passkey support'],
    [ScrollText, 'Full audit trail'],
    [Wallet, 'Prepaid agency wallets'],
    [ShieldCheck, 'Isolated agency data'],
];

const steps: [LucideIcon, string, string][] = [
    [FileCheck2, 'Apply', 'Send a partner inquiry. We review every agency.'],
    [
        KeyRound,
        'Get your account',
        'We create your agency and send a secure invitation.',
    ],
    [
        Wallet,
        'Fund your wallet',
        'Register a payment. It becomes spendable once verified.',
    ],
    [Plane, 'Search and book', 'Compare fares, hold funds and issue tickets.'],
];

function Heading({
    eyebrow,
    title,
    text,
    center = false,
}: {
    eyebrow: string;
    title: string;
    text?: string;
    center?: boolean;
}) {
    return (
        <div className={center ? 'mx-auto max-w-2xl text-center' : 'max-w-2xl'}>
            <p className="text-xs font-bold tracking-[0.18em] text-brand uppercase">
                {eyebrow}
            </p>
            <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight text-balance sm:text-4xl">
                {title}
            </h2>
            {text && <p className="mt-3 text-lg text-soft">{text}</p>}
        </div>
    );
}

function Section({
    id,
    className = '',
    children,
}: {
    id?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section id={id} className={`scroll-mt-20 py-20 ${className}`}>
            <div className="mx-auto max-w-7xl px-4 sm:px-6">{children}</div>
        </section>
    );
}

function FeatureCards({ items }: { items: Card[] }) {
    return (
        <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {items.map(([Icon, title, text]) => (
                <article
                    key={title}
                    className="group relative overflow-hidden rounded-3xl border border-line bg-surface p-6 transition-all duration-300 hover:-translate-y-1 hover:border-brand/40 hover:shadow-xl hover:shadow-brand/10"
                >
                    <span className="grid size-12 place-items-center rounded-2xl bg-brand-soft text-brand transition-colors group-hover:bg-brand group-hover:text-white">
                        <Icon className="size-6" aria-hidden />
                    </span>
                    <h3 className="mt-5 font-display text-lg font-bold">
                        {title}
                    </h3>
                    <p className="mt-2 text-sm leading-relaxed text-soft">
                        {text}
                    </p>
                </article>
            ))}
        </div>
    );
}

/** A picture of the product built from HTML, so no screenshot has to be downloaded. */
function ProductPreview() {
    const tiles = [
        ['Bookings', '128'],
        ['Tickets issued', '97'],
        ['Wallet', 'USD 4,421'],
    ];

    return (
        <div aria-hidden className="relative">
            <div className="absolute -inset-2 -z-10 rounded-[2.5rem] bg-gradient-to-br from-brand/20 via-transparent to-sky-400/20 blur-2xl" />
            <div className="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xl shadow-slate-900/10">
                <div className="flex items-center gap-1.5 border-b border-line bg-page px-4 py-3">
                    <span className="size-2.5 rounded-full bg-red-400" />
                    <span className="size-2.5 rounded-full bg-amber-400" />
                    <span className="size-2.5 rounded-full bg-green-400" />
                    <span className="ml-3 rounded-md bg-surface px-3 py-0.5 text-[11px] text-soft">
                        agency.ataflights.example
                    </span>
                </div>
                <div className="grid grid-cols-[3.5rem_1fr]">
                    <div className="space-y-2 border-r border-line p-3">
                        {[0, 1, 2, 3, 4].map((i) => (
                            <span
                                key={i}
                                className={`block h-8 rounded-lg ${i === 0 ? 'bg-brand' : 'bg-slate-500/10'}`}
                            />
                        ))}
                    </div>
                    <div className="space-y-4 p-5">
                        <div className="grid grid-cols-3 gap-3">
                            {tiles.map(([label, value]) => (
                                <div
                                    key={label}
                                    className="rounded-xl border border-line p-3"
                                >
                                    <p className="text-[11px] text-soft">
                                        {label}
                                    </p>
                                    <p className="font-display text-lg font-extrabold">
                                        {value}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <div className="flex h-28 items-end gap-2 rounded-xl border border-line p-3">
                            {[30, 45, 38, 60, 52, 75, 64, 88, 70, 95].map(
                                (h, i) => (
                                    <span
                                        key={i}
                                        className="flex-1 rounded-t bg-brand"
                                        style={{
                                            height: `${h}%`,
                                            opacity: 0.35 + i * 0.065,
                                        }}
                                    />
                                ),
                            )}
                        </div>
                        {['KBL → DXB', 'HEA → IST'].map((r) => (
                            <div
                                key={r}
                                className="flex items-center justify-between rounded-xl border border-line px-3 py-2 text-xs"
                            >
                                <span className="flex items-center gap-2 font-semibold">
                                    <Plane className="size-3.5 text-brand" />
                                    {r}
                                </span>
                                <span className="rounded-full bg-green-100 px-2 py-0.5 font-semibold text-green-800">
                                    Ticketed
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
            <p className="mt-3 text-center text-xs text-soft">
                Illustration with sample data
            </p>
        </div>
    );
}

function InquiryForm() {
    const form = useForm({
        type: 'partner',
        agency_name: '',
        contact_name: '',
        email: '',
        phone: '',
        city: '',
        message: '',
        website: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/inquiries', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };
    const input = (
        name: 'agency_name' | 'contact_name' | 'email' | 'phone' | 'city',
        label: string,
        type = 'text',
        required = true,
    ) => (
        <Field label={label} htmlFor={name} error={form.errors[name]}>
            <Input
                id={name}
                type={type}
                required={required}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );

    return (
        <form
            onSubmit={submit}
            className="grid gap-4 rounded-3xl border border-line bg-surface p-6 shadow-xl shadow-slate-900/5 sm:grid-cols-2 sm:p-8"
        >
            <div className="sm:col-span-2">
                <RadioGroup
                    name="type"
                    value={form.data.type}
                    onChange={(v) => form.setData('type', v)}
                    options={[
                        { value: 'partner', label: 'Become a partner' },
                        { value: 'contact', label: 'General question' },
                    ]}
                />
            </div>
            {input(
                'agency_name',
                'Agency name',
                'text',
                form.data.type === 'partner',
            )}
            {input('contact_name', 'Contact person')}
            {input('email', 'Email', 'email')}
            {input('phone', 'Phone number', 'tel')}
            {input('city', 'City', 'text', false)}
            <Field
                label="Message"
                htmlFor="message"
                error={form.errors.message}
                className="sm:col-span-2"
            >
                <Textarea
                    id="message"
                    required
                    value={form.data.message}
                    onChange={(e) => form.setData('message', e.target.value)}
                />
            </Field>
            {/* Honeypot against spam bots; hidden from people. */}
            <input
                type="text"
                tabIndex={-1}
                autoComplete="off"
                aria-hidden
                className="hidden"
                value={form.data.website}
                onChange={(e) => form.setData('website', e.target.value)}
            />
            <Button
                type="submit"
                size="lg"
                className="rounded-full sm:col-span-2 sm:justify-self-start"
                disabled={form.processing}
            >
                {form.processing ? <Spinner /> : <ArrowRight />} Send inquiry
            </Button>
        </form>
    );
}

export default function Home({
    content,
    partners,
}: {
    content: Record<string, string>;
    partners: Partner[];
}) {
    return (
        <PublicShell content={content}>
            <Head title="Flight booking for travel agencies">
                <meta name="description" content={content.hero_text} />
            </Head>

            {/*
              HERO: a light sky scene. Text on the left, a large aircraft illustration on the right.
              The search card below overlaps the bottom of this section (negative margin).
            */}
            <section id="home" className="relative isolate overflow-hidden">
                {/* Pale-blue sky, clouds and a dotted flight path (see components/aet/sky.tsx). */}
                <SkyBackdrop />

                <div className="mx-auto grid max-w-7xl items-center gap-10 px-4 pt-16 pb-44 sm:px-6 sm:pt-24 lg:grid-cols-[1.05fr_1fr]">
                    {/* Left column: message and calls to action. */}
                    <div>
                        <p className="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white/80 px-4 py-1.5 text-xs font-semibold tracking-wide text-brand shadow-sm backdrop-blur">
                            <Plane
                                className="size-3.5 -rotate-45"
                                aria-hidden
                            />{' '}
                            B2B flight booking for travel agencies
                        </p>
                        <h1 className="mt-6 max-w-3xl font-display text-5xl leading-[1.05] font-extrabold tracking-tight text-balance text-ink sm:text-6xl">
                            {content.hero_title}
                        </h1>
                        <p className="mt-6 max-w-xl text-lg leading-relaxed text-soft">
                            {content.hero_text}
                        </p>
                        <div className="mt-9 flex flex-wrap gap-3">
                            {/* Scrolls down to the search card. */}
                            <a
                                href="#search"
                                className={buttonClasses(
                                    'default',
                                    'lg',
                                    'rounded-full px-7 shadow-xl shadow-brand/25',
                                )}
                            >
                                Search Flights <ArrowRight />
                            </a>
                            {/* Scrolls down to the partner inquiry form. */}
                            <a
                                href="#contact"
                                className={buttonClasses(
                                    'outline',
                                    'lg',
                                    'rounded-full border-blue-200 bg-white/80 px-7 text-brand backdrop-blur hover:bg-white',
                                )}
                            >
                                Become a Partner
                            </a>
                            <Link
                                href="/login"
                                className={buttonClasses(
                                    'ghost',
                                    'lg',
                                    'rounded-full px-6 text-ink hover:bg-white/70',
                                )}
                            >
                                Agency Login
                            </Link>
                        </div>
                    </div>

                    {/* Right column: the aircraft with two small reassurance chips floating around it. */}
                    <div className="relative mx-auto w-full max-w-xl">
                        {/* A slight tilt makes the jet look like it is climbing. */}
                        <Jetliner className="-rotate-[5deg] drop-shadow-[0_30px_40px_rgba(37,99,235,0.25)]" />

                        {/* Floating chips are decoration; they only state facts about how the platform works. */}
                        <div className="absolute -top-2 left-0 flex items-center gap-2 rounded-2xl border border-blue-100 bg-white/90 px-4 py-2.5 text-sm font-semibold shadow-xl shadow-blue-900/10 backdrop-blur">
                            <ShieldCheck
                                className="size-5 text-emerald-600"
                                aria-hidden
                            />
                            Verified partner agencies
                        </div>
                        <div className="absolute right-0 -bottom-6 flex items-center gap-2 rounded-2xl border border-blue-100 bg-white/90 px-4 py-2.5 text-sm font-semibold shadow-xl shadow-blue-900/10 backdrop-blur">
                            <BadgeCheck
                                className="size-5 text-brand"
                                aria-hidden
                            />
                            Prices confirmed before you pay
                        </div>
                    </div>
                </div>
            </section>

            <div
                id="search"
                className="relative z-10 mx-auto -mt-32 max-w-6xl scroll-mt-24 px-4 sm:px-6"
            >
                <div className="rounded-[2rem] border border-white/60 bg-surface/95 p-5 shadow-2xl shadow-blue-900/10 backdrop-blur sm:p-7">
                    {content.public_search_enabled === '1' ? (
                        <>
                            <FlightSearchForm />
                            <p className="mt-4 text-xs text-soft">
                                Sign in with your agency account to see flights
                                and prices. Agency accounts are created by
                                ATAFlights.
                            </p>
                        </>
                    ) : (
                        <p className="py-8 text-center text-soft">
                            Flight search is available to partner agencies after
                            login.
                        </p>
                    )}
                </div>
            </div>

            <div className="mx-auto mt-14 max-w-7xl px-4 sm:px-6">
                <ul className="flex flex-wrap items-center justify-center gap-x-10 gap-y-4 text-sm font-semibold text-soft">
                    {trust.map(([Icon, label]) => (
                        <li key={label} className="flex items-center gap-2">
                            <Icon className="size-4 text-brand" aria-hidden />
                            {label}
                        </li>
                    ))}
                </ul>
            </div>

            <Section id="services">
                <Heading
                    center
                    eyebrow="What we do"
                    title="Everything a travel agency needs to sell flights"
                    text="From search to refund, one workspace for your team."
                />
                <FeatureCards items={services} />
            </Section>

            <Section className="bg-page">
                <div className="grid items-center gap-14 lg:grid-cols-2">
                    <div>
                        <Heading
                            eyebrow="How it works"
                            title="From inquiry to first ticket"
                            text="Accounts are created by invitation, so every agency on the platform is known and approved."
                        />
                        <ol className="mt-10 space-y-6">
                            {steps.map(([Icon, title, text], i) => (
                                <li key={title} className="flex gap-4">
                                    <span className="relative grid size-12 shrink-0 place-items-center rounded-2xl bg-brand text-white shadow-lg shadow-brand/30">
                                        <Icon className="size-5" aria-hidden />
                                        <span className="absolute -top-2 -right-2 grid size-5 place-items-center rounded-full bg-surface text-[11px] font-bold text-brand ring-1 ring-line">
                                            {i + 1}
                                        </span>
                                    </span>
                                    <div>
                                        <h3 className="font-display font-bold">
                                            {title}
                                        </h3>
                                        <p className="text-sm text-soft">
                                            {text}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </div>
                    <ProductPreview />
                </div>
            </Section>

            <Section id="about">
                <Heading
                    center
                    eyebrow="About us"
                    title="Why choose ATAFlights?"
                    text={content.about_text}
                />
                <FeatureCards items={reasons} />
            </Section>

            <Section id="partners" className="bg-page">
                <Heading
                    center
                    eyebrow="Our network"
                    title="Trusted by Professional Travel Agencies"
                />
                {partners.length === 0 ? (
                    <p className="mt-10 text-center text-soft">
                        Partner agencies will appear here.
                    </p>
                ) : (
                    <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        {partners.map((p) => (
                            <article
                                key={p.name}
                                className="flex flex-col items-center gap-2 rounded-3xl border border-line bg-surface p-7 text-center transition-all hover:-translate-y-1 hover:shadow-xl hover:shadow-slate-900/10"
                            >
                                {p.logo_path ? (
                                    <img
                                        src={`/storage/${p.logo_path}`}
                                        alt={`${p.name} logo`}
                                        loading="lazy"
                                        className="h-16 object-contain"
                                    />
                                ) : (
                                    <span className="grid size-16 place-items-center rounded-2xl bg-gradient-to-br from-[#60a5fa] to-[#2563eb] font-display text-xl font-extrabold text-white">
                                        {p.name
                                            .split(' ')
                                            .map((w) => w[0])
                                            .slice(0, 2)
                                            .join('')}
                                    </span>
                                )}
                                <h3 className="mt-2 font-display font-bold">
                                    {p.name}
                                </h3>
                                <p className="text-sm text-soft">
                                    {p.city}, {p.country}
                                </p>
                                <p className="mt-1 flex items-center gap-1 rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800 dark:bg-green-950 dark:text-green-300">
                                    <CheckCircle2
                                        className="size-3.5"
                                        aria-hidden
                                    />{' '}
                                    Approved partner
                                </p>
                                {p.website && (
                                    <a
                                        href={p.website}
                                        target="_blank"
                                        rel="noreferrer nofollow"
                                        className="text-xs font-semibold text-brand hover:underline"
                                    >
                                        Visit website
                                    </a>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </Section>

            {/* CALL TO ACTION: a light band with an aircraft-window picture and a clear partner button. */}
            <section className="px-4 sm:px-6">
                <div className="relative mx-auto grid max-w-7xl items-center gap-8 overflow-hidden rounded-[2rem] border border-blue-100 bg-gradient-to-r from-[#dbeafe] via-[#e8f1ff] to-white px-8 py-12 sm:px-16 md:grid-cols-[1.3fr_1fr]">
                    {/* A soft cloud behind the text adds depth without adding clutter. */}
                    <Cloud
                        className="absolute -bottom-4 left-[-2%] w-64"
                        opacity={0.8}
                    />
                    <div className="relative">
                        <h2 className="font-display text-3xl font-extrabold tracking-tight text-ink sm:text-4xl">
                            Ready to grow your agency with us?
                        </h2>
                        <p className="mt-3 max-w-xl text-soft">
                            Tell us about your agency. We review every
                            application personally.
                        </p>
                        {/* Scrolls to the partner inquiry form further down the page. */}
                        <a
                            href="#contact"
                            className={buttonClasses(
                                'default',
                                'lg',
                                'mt-7 rounded-full px-8 shadow-xl shadow-brand/25',
                            )}
                        >
                            Become a Partner <ArrowRight />
                        </a>
                    </div>
                    {/* The cabin-window picture, hidden on very small screens to keep the band compact. */}
                    <div className="relative mx-auto hidden w-44 md:block">
                        <AirplaneWindow className="drop-shadow-2xl" />
                    </div>
                </div>
            </section>

            <Section id="contact">
                <div className="grid gap-12 lg:grid-cols-[1fr_1.4fr]">
                    <div>
                        <Heading
                            eyebrow="Contact us"
                            title="Become a partner"
                            text="Sending this form does not create an account. We will contact you after reviewing your agency."
                        />
                        <ul className="mt-8 space-y-2 text-sm text-soft">
                            {[
                                content.contact_email,
                                content.contact_phone,
                                content.contact_address,
                            ]
                                .filter(Boolean)
                                .map((line) => (
                                    <li key={line}>{line}</li>
                                ))}
                        </ul>
                    </div>
                    <InquiryForm />
                </div>
            </Section>
        </PublicShell>
    );
}
