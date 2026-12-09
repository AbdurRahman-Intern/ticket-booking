import { Head, Link, useForm } from '@inertiajs/react';
import {
    BadgeCheck,
    Building2,
    CalendarCheck,
    Globe,
    Handshake,
    Headphones,
    Home as HomeIcon,
    Layers,
    Plane,
    ReceiptText,
    RotateCcw,
    ShieldCheck,
    Tags,
    Zap,
} from 'lucide-react';
import type { FormEvent } from 'react';
import FlightSearchForm from '@/components/aet/flight-search';
import { Field, RadioGroup, Textarea } from '@/components/aet/form';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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

const services = [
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
] as const;

const reasons = [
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
] as const;

function Cards({ items }: { items: typeof services | typeof reasons }) {
    return (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {items.map(([Icon, title, text]) => (
                <Card
                    key={title}
                    className="p-5 transition-shadow hover:shadow-md"
                >
                    <span className="grid size-10 place-items-center rounded-lg bg-brand/10 text-brand">
                        <Icon className="size-5" aria-hidden />
                    </span>
                    <h3 className="mt-4 font-semibold">{title}</h3>
                    <p className="mt-1 text-sm text-soft">{text}</p>
                </Card>
            ))}
        </div>
    );
}

function Section({
    id,
    title,
    text,
    children,
}: {
    id: string;
    title: string;
    text?: string;
    children: React.ReactNode;
}) {
    return (
        <section id={id} className="mx-auto max-w-6xl scroll-mt-20 px-4 py-16">
            <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {title}
            </h2>
            {text && <p className="mt-2 max-w-2xl text-soft">{text}</p>}
            <div className="mt-8">{children}</div>
        </section>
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
        <Card className="p-6">
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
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
                        onChange={(e) =>
                            form.setData('message', e.target.value)
                        }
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
                    className="sm:col-span-2 sm:justify-self-start"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />} Send inquiry
                </Button>
            </form>
        </Card>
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

            <section
                id="home"
                className="relative overflow-hidden bg-navy text-white"
            >
                {/* Lightweight inline artwork: a flight path over a dotted sky, no large image download. */}
                <svg
                    aria-hidden
                    className="absolute inset-0 size-full"
                    viewBox="0 0 1200 500"
                    preserveAspectRatio="xMidYMid slice"
                    fill="none"
                >
                    <defs>
                        <pattern
                            id="dots"
                            width="24"
                            height="24"
                            patternUnits="userSpaceOnUse"
                        >
                            <circle
                                cx="2"
                                cy="2"
                                r="1.2"
                                fill="#38bdf8"
                                opacity="0.18"
                            />
                        </pattern>
                    </defs>
                    <rect width="1200" height="500" fill="url(#dots)" />
                    <path
                        d="M-20 440 C 300 420, 700 340, 1010 110"
                        stroke="#0ea5e9"
                        strokeWidth="2"
                        strokeDasharray="6 10"
                    />
                    <path
                        d="M-20 520 C 420 520, 900 430, 1230 250"
                        stroke="#2563eb"
                        strokeWidth="1.5"
                        opacity="0.6"
                    />
                </svg>
                <Plane
                    aria-hidden
                    className="absolute top-12 right-[12%] hidden size-28 text-sky-300/80 md:block"
                    strokeWidth={1}
                />
                <div className="relative mx-auto max-w-6xl px-4 pt-20 pb-36">
                    <h1 className="max-w-2xl text-4xl font-extrabold tracking-tight sm:text-5xl">
                        {content.hero_title}
                    </h1>
                    <p className="mt-5 max-w-xl text-lg text-sky-100">
                        {content.hero_text}
                    </p>
                    <div className="mt-8 flex flex-wrap gap-3">
                        <a
                            href="#search"
                            className={buttonClasses('default', 'lg')}
                        >
                            Search Flights
                        </a>
                        <a
                            href="#contact"
                            className={buttonClasses(
                                'outline',
                                'lg',
                                'border-white/30 bg-transparent text-white hover:bg-white/10',
                            )}
                        >
                            Become a Partner
                        </a>
                        <Link
                            href="/login"
                            className={buttonClasses(
                                'ghost',
                                'lg',
                                'text-white hover:bg-white/10',
                            )}
                        >
                            Agency Login
                        </Link>
                    </div>
                </div>
            </section>

            <div
                id="search"
                className="relative z-10 mx-auto -mt-20 max-w-6xl scroll-mt-20 px-4"
            >
                <Card className="p-5 shadow-xl sm:p-6">
                    {content.public_search_enabled === '1' ? (
                        <>
                            <FlightSearchForm />
                            <p className="mt-3 text-xs text-soft">
                                Results are demonstration data until airline
                                connections are live. Booking requires an agency
                                account.
                            </p>
                        </>
                    ) : (
                        <p className="py-6 text-center text-soft">
                            Flight search is available to partner agencies after
                            login.
                        </p>
                    )}
                </Card>
            </div>

            <Section id="about" title="About us" text={content.about_text}>
                <h3 className="mb-4 text-lg font-semibold">
                    Why choose AET Tickets?
                </h3>
                <Cards items={reasons} />
            </Section>

            <Section id="services" title="Our services">
                <Cards items={services} />
            </Section>

            <Section
                id="partners"
                title="Trusted by Professional Travel Agencies"
            >
                {partners.length === 0 ? (
                    <p className="text-soft">
                        Partner agencies will appear here.
                    </p>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {partners.map((p) => (
                            <Card
                                key={p.name}
                                className="flex flex-col items-center gap-2 p-6 text-center"
                            >
                                {p.logo_path ? (
                                    <img
                                        src={`/storage/${p.logo_path}`}
                                        alt={`${p.name} logo`}
                                        loading="lazy"
                                        className="h-14 object-contain"
                                    />
                                ) : (
                                    <span className="grid size-14 place-items-center rounded-xl bg-navy text-lg font-bold text-white">
                                        {p.name
                                            .split(' ')
                                            .map((w) => w[0])
                                            .slice(0, 2)
                                            .join('')}
                                    </span>
                                )}
                                <p className="font-semibold">{p.name}</p>
                                <p className="text-sm text-soft">
                                    {p.city}, {p.country}
                                </p>
                                <p className="flex items-center gap-1 text-xs font-semibold text-success">
                                    <BadgeCheck
                                        className="size-4"
                                        aria-hidden
                                    />{' '}
                                    Approved partner
                                </p>
                                {p.website && (
                                    <a
                                        href={p.website}
                                        target="_blank"
                                        rel="noreferrer nofollow"
                                        className="text-xs font-semibold text-brand"
                                    >
                                        Visit website
                                    </a>
                                )}
                            </Card>
                        ))}
                    </div>
                )}
            </Section>

            <Section
                id="contact"
                title="Become a partner"
                text="Tell us about your agency. We review every application; sending this form does not create an account."
            >
                <InquiryForm />
            </Section>
        </PublicShell>
    );
}
