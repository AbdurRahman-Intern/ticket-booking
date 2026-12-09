/** Passenger details, then review, then confirm. */
import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Itinerary } from '@/components/aet/flight';
import { Field, Select } from '@/components/aet/form';
import {
    ErrorState,
    PageHeader,
    PriceBreakdown,
    StepIndicator,
} from '@/components/aet/ui';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, humanize } from '@/lib/format';
import type { Offer, PriceBreakdownData } from '@/types';

type Props = {
    offer: Omit<Offer, 'price'>;
    price: PriceBreakdownData;
    travellers: { adult: number; child: number; infant: number };
    fareRules: string;
    wallet: { available: number; currency: string };
    canIssue: boolean;
    idempotencyKey: string;
    contact: { email: string; phone: string };
};

type Passenger = {
    type: string;
    title: string;
    first_name: string;
    middle_name: string;
    last_name: string;
    gender: string;
    date_of_birth: string;
    nationality: string;
    passport_number: string;
    passport_country: string;
    passport_expiry: string;
};

const textFields: {
    key: keyof Passenger;
    label: string;
    type?: string;
    optional?: boolean;
}[] = [
    { key: 'first_name', label: 'First name (as in passport)' },
    { key: 'middle_name', label: 'Middle name', optional: true },
    { key: 'last_name', label: 'Last name' },
    { key: 'date_of_birth', label: 'Date of birth', type: 'date' },
    { key: 'nationality', label: 'Nationality' },
    { key: 'passport_number', label: 'Passport number' },
    { key: 'passport_country', label: 'Passport issuing country' },
    { key: 'passport_expiry', label: 'Passport expiry', type: 'date' },
];

export default function CreateBooking({
    offer,
    price,
    travellers,
    fareRules,
    wallet,
    canIssue,
    idempotencyKey,
    contact,
}: Props) {
    const [step, setStep] = useState(0);
    const pageErrors = usePage().props.errors as Record<string, string>;
    const types = Object.entries(travellers).flatMap(([type, count]) =>
        Array<string>(count).fill(type),
    );
    const form = useForm({
        offer_id: offer.id,
        idempotency_key: idempotencyKey,
        expected_total: price.total,
        issue_now: canIssue,
        contact_email: contact.email,
        contact_phone: contact.phone,
        passengers: types.map((type): Passenger => ({
            type,
            title: type === 'adult' ? 'Mr' : 'Mstr',
            first_name: '',
            middle_name: '',
            last_name: '',
            gender: 'male',
            date_of_birth: '',
            nationality: 'Afghan',
            passport_number: '',
            passport_country: 'Afghanistan',
            passport_expiry: '',
        })),
    });
    const remaining = wallet.available - price.total;
    const errors = { ...pageErrors, ...form.errors } as Record<string, string>;

    const update = (index: number, key: keyof Passenger, value: string) =>
        form.setData(
            'passengers',
            form.data.passengers.map((p, i) =>
                i === index ? { ...p, [key]: value } : p,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (step === 0) {
            setStep(1);
            window.scrollTo(0, 0);

            return;
        }
        // The button is disabled while processing; the server also blocks duplicates.
        form.post('/bookings', { onError: () => setStep(0) });
    };

    return (
        <>
            <Head title="Complete booking" />
            <PageHeader
                title="Complete booking"
                description={`${offer.airlineName} · ${humanize(offer.cabin)} · ${offer.baggage}`}
            />
            <StepIndicator
                steps={[
                    'Search',
                    'Select',
                    'Passengers',
                    'Review',
                    'Confirmation',
                ]}
                current={step + 2}
            />
            {offer.isDemo && (
                <ErrorState message="Demonstration fare. No airline reservation or valid ticket will be created." />
            )}
            {Object.keys(errors).length > 0 && (
                <ErrorState message={Object.values(errors)[0]} />
            )}

            <form
                onSubmit={submit}
                className="grid items-start gap-4 lg:grid-cols-[1fr_22rem]"
            >
                <div className="space-y-4">
                    {step === 0 ? (
                        <>
                            {form.data.passengers.map((p, i) => (
                                <Card key={i} className="p-5">
                                    <h2 className="mb-4 text-sm font-semibold">
                                        Passenger {i + 1} · {humanize(p.type)}
                                    </h2>
                                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                        <Field
                                            label="Title"
                                            htmlFor={`title-${i}`}
                                        >
                                            <Select
                                                id={`title-${i}`}
                                                value={p.title}
                                                onChange={(e) =>
                                                    update(
                                                        i,
                                                        'title',
                                                        e.target.value,
                                                    )
                                                }
                                                options={[
                                                    'Mr',
                                                    'Mrs',
                                                    'Ms',
                                                    'Mstr',
                                                    'Miss',
                                                ].map((v) => ({
                                                    value: v,
                                                    label: v,
                                                }))}
                                            />
                                        </Field>
                                        <Field
                                            label="Gender"
                                            htmlFor={`gender-${i}`}
                                        >
                                            <Select
                                                id={`gender-${i}`}
                                                value={p.gender}
                                                onChange={(e) =>
                                                    update(
                                                        i,
                                                        'gender',
                                                        e.target.value,
                                                    )
                                                }
                                                options={[
                                                    {
                                                        value: 'male',
                                                        label: 'Male',
                                                    },
                                                    {
                                                        value: 'female',
                                                        label: 'Female',
                                                    },
                                                ]}
                                            />
                                        </Field>
                                        {textFields.map((f) => (
                                            <Field
                                                key={f.key}
                                                label={f.label}
                                                htmlFor={`${f.key}-${i}`}
                                                error={
                                                    errors[
                                                        `passengers.${i}.${f.key}`
                                                    ]
                                                }
                                            >
                                                <Input
                                                    id={`${f.key}-${i}`}
                                                    type={f.type ?? 'text'}
                                                    required={!f.optional}
                                                    value={p[f.key]}
                                                    autoComplete="off"
                                                    onChange={(e) =>
                                                        update(
                                                            i,
                                                            f.key,
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        ))}
                                    </div>
                                </Card>
                            ))}
                            <Card className="grid gap-3 p-5 sm:grid-cols-2">
                                <Field
                                    label="Contact email"
                                    htmlFor="email"
                                    error={errors.contact_email}
                                >
                                    <Input
                                        id="email"
                                        type="email"
                                        required
                                        value={form.data.contact_email}
                                        onChange={(e) =>
                                            form.setData(
                                                'contact_email',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Contact phone"
                                    htmlFor="phone"
                                    error={errors.contact_phone}
                                >
                                    <Input
                                        id="phone"
                                        required
                                        value={form.data.contact_phone}
                                        onChange={(e) =>
                                            form.setData(
                                                'contact_phone',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </Card>
                        </>
                    ) : (
                        <Card className="p-5">
                            <h2 className="mb-3 text-sm font-semibold">
                                Passengers
                            </h2>
                            <ul className="divide-y divide-line text-sm">
                                {form.data.passengers.map((p, i) => (
                                    <li key={i} className="py-2">
                                        <span className="font-medium">
                                            {p.title} {p.first_name}{' '}
                                            {p.middle_name} {p.last_name}
                                        </span>
                                        <span className="block text-xs text-soft">
                                            {humanize(p.type)} · born{' '}
                                            {p.date_of_birth} · passport{' '}
                                            {p.passport_number}, expires{' '}
                                            {p.passport_expiry}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="mt-3 text-sm text-soft">
                                Contact: {form.data.contact_email} ·{' '}
                                {form.data.contact_phone}
                            </p>
                        </Card>
                    )}
                    <Card className="p-5">
                        <h2 className="mb-3 text-sm font-semibold">
                            Itinerary and fare conditions
                        </h2>
                        <Itinerary slices={offer.slices} />
                        <p className="mt-4 text-sm text-soft">{fareRules}</p>
                    </Card>
                </div>

                <Card className="space-y-4 p-5 lg:sticky lg:top-20">
                    <h2 className="text-sm font-semibold">Price breakdown</h2>
                    <PriceBreakdown price={price} />
                    <dl className="space-y-1 rounded-lg bg-slate-500/10 p-3 text-sm">
                        <div className="flex justify-between">
                            <dt>Available balance</dt>
                            <dd className="tabular-nums">
                                {formatMoney(wallet.available, wallet.currency)}
                            </dd>
                        </div>
                        <div className="flex justify-between font-semibold">
                            <dt>Balance after</dt>
                            <dd
                                className={`tabular-nums ${remaining < 0 ? 'text-red-600' : ''}`}
                            >
                                {formatMoney(remaining, wallet.currency)}
                            </dd>
                        </div>
                    </dl>
                    {canIssue && (
                        <label className="flex items-start gap-2 text-sm">
                            <Checkbox
                                checked={form.data.issue_now}
                                onChange={(e) =>
                                    form.setData('issue_now', e.target.checked)
                                }
                            />
                            Issue tickets immediately. Otherwise the funds stay
                            held until you issue or cancel.
                        </label>
                    )}
                    {remaining < 0 && (
                        <ErrorState message="Insufficient balance. Register a payment first." />
                    )}
                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={form.processing || remaining < 0}
                    >
                        {form.processing && <Spinner />}{' '}
                        {step === 0 ? 'Review booking' : 'Confirm booking'}
                    </Button>
                    {step === 1 && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="w-full"
                            onClick={() => setStep(0)}
                        >
                            Edit passengers
                        </Button>
                    )}
                </Card>
            </form>
        </>
    );
}
