/**
 * The flight search form. It only collects a typed SearchCriteria and navigates to
 * /flights; all business rules (validation, pricing, providers) live in Laravel.
 */
import { router, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    ChevronDown,
    MapPin,
    Minus,
    Plus,
    Search,
    Trash2,
    Users,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Field, RadioGroup, Select } from '@/components/aet/form';
import { Button } from '@/components/ui/button';
import { fieldClasses, Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { Airport, SearchCriteria } from '@/types';

/** Close a popover when the user clicks elsewhere or presses Escape. */
function useDismiss(open: boolean, close: () => void) {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;
        const onPointer = (e: PointerEvent) =>
            !ref.current?.contains(e.target as Node) && close();
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && close();
        document.addEventListener('pointerdown', onPointer);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('pointerdown', onPointer);
            document.removeEventListener('keydown', onKey);
        };
    }, [open, close]);

    return ref;
}

export function AirportAutocomplete({
    label,
    value,
    onChange,
    initial,
    error,
}: {
    label: string;
    value: string;
    onChange: (code: string) => void;
    initial?: Airport;
    error?: string;
}) {
    const id = useId();
    const [text, setText] = useState(
        initial ? `${initial.city} (${initial.iata_code})` : value,
    );
    const [options, setOptions] = useState<Airport[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const [typed, setTyped] = useState('');
    const ref = useDismiss(open, () => setOpen(false));

    // Debounce: wait until typing pauses before asking the server.
    useEffect(() => {
        if (!open) return;
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/airports?q=${encodeURIComponent(typed)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => (r.ok ? r.json() : []))
                .then((list: Airport[]) => {
                    setOptions(list);
                    setActive(0);
                })
                .catch(() => {});
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [typed, open]);

    const choose = (airport: Airport) => {
        onChange(airport.iata_code);
        setText(`${airport.city} (${airport.iata_code})`);
        setOpen(false);
    };

    // The parent may change the value (swap button).
    const shown = value && !text.includes(`(${value})`) && !open ? value : text;

    return (
        <Field label={label} htmlFor={id} error={error} className="min-w-0">
            <div ref={ref} className="relative">
                <MapPin
                    className="pointer-events-none absolute top-3 left-3 size-4 text-soft"
                    aria-hidden
                />
                <input
                    id={id}
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={`${id}-list`}
                    autoComplete="off"
                    placeholder="City or airport"
                    value={shown}
                    className={cn(fieldClasses, 'h-10 pl-9')}
                    onFocus={(e) => {
                        e.target.select();
                        setTyped('');
                        setOpen(true);
                    }}
                    onChange={(e) => {
                        setText(e.target.value);
                        setTyped(e.target.value);
                        setOpen(true);
                        onChange('');
                    }}
                    onKeyDown={(e) => {
                        if (!open) return;
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            setActive((a) =>
                                Math.min(a + 1, options.length - 1),
                            );
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            setActive((a) => Math.max(a - 1, 0));
                        } else if (e.key === 'Enter' && options[active]) {
                            e.preventDefault();
                            choose(options[active]);
                        } else if (e.key === 'Tab') {
                            setOpen(false);
                        }
                    }}
                />
                {open && options.length > 0 && (
                    <ul
                        id={`${id}-list`}
                        role="listbox"
                        className="absolute z-30 mt-1 max-h-72 w-full min-w-64 overflow-auto rounded-lg border border-line bg-surface p-1 shadow-xl"
                    >
                        {options.map((a, i) => (
                            <li
                                key={a.iata_code}
                                role="option"
                                aria-selected={i === active}
                            >
                                <button
                                    type="button"
                                    tabIndex={-1}
                                    onClick={() => choose(a)}
                                    onMouseEnter={() => setActive(i)}
                                    className={cn(
                                        'flex w-full cursor-pointer items-center justify-between gap-3 rounded-md px-3 py-2 text-left text-sm',
                                        i === active && 'bg-slate-500/10',
                                    )}
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">
                                            {a.city}, {a.country}
                                        </span>
                                        <span className="block truncate text-xs text-soft">
                                            {a.name}
                                        </span>
                                    </span>
                                    <span className="text-xs font-bold text-brand">
                                        {a.iata_code}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Field>
    );
}

type Counts = { adults: number; children: number; infants: number };

export function PassengerSelector({
    value,
    onChange,
}: {
    value: Counts;
    onChange: (next: Counts) => void;
}) {
    const [open, setOpen] = useState(false);
    const ref = useDismiss(open, () => setOpen(false));
    const total = value.adults + value.children + value.infants;
    const rows: {
        key: keyof Counts;
        label: string;
        hint: string;
        min: number;
        max: number;
    }[] = [
        {
            key: 'adults',
            label: 'Adults',
            hint: '12 years and over',
            min: 1,
            max: 9 - value.children,
        },
        {
            key: 'children',
            label: 'Children',
            hint: '2 to 11 years',
            min: 0,
            max: 9 - value.adults,
        },
        {
            key: 'infants',
            label: 'Infants',
            hint: 'Under 2, on lap',
            min: 0,
            max: Math.min(4, value.adults),
        },
    ];
    const step = (key: keyof Counts, delta: number) => {
        const next = { ...value, [key]: value[key] + delta };
        next.infants = Math.min(next.infants, next.adults);
        onChange(next);
    };

    return (
        <div ref={ref} className="relative">
            <button
                type="button"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
                className={cn(
                    fieldClasses,
                    'flex h-10 cursor-pointer items-center justify-between gap-2',
                )}
            >
                <span className="flex items-center gap-2">
                    <Users className="size-4 text-soft" aria-hidden /> {total}{' '}
                    passenger{total > 1 ? 's' : ''}
                </span>
                <ChevronDown className="size-4 text-soft" aria-hidden />
            </button>
            {open && (
                <div className="absolute z-30 mt-1 w-64 space-y-3 rounded-lg border border-line bg-surface p-3 shadow-xl">
                    {rows.map((row) => (
                        <div
                            key={row.key}
                            className="flex items-center justify-between gap-3"
                        >
                            <span>
                                <span className="block text-sm font-medium">
                                    {row.label}
                                </span>
                                <span className="block text-xs text-soft">
                                    {row.hint}
                                </span>
                            </span>
                            <span className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={`Fewer ${row.label}`}
                                    disabled={value[row.key] <= row.min}
                                    onClick={() => step(row.key, -1)}
                                >
                                    <Minus />
                                </Button>
                                <span className="w-4 text-center text-sm tabular-nums">
                                    {value[row.key]}
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={`More ${row.label}`}
                                    disabled={value[row.key] >= row.max}
                                    onClick={() => step(row.key, 1)}
                                >
                                    <Plus />
                                </Button>
                            </span>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

const today = () => {
    const d = new Date();

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export function DatePicker({
    label,
    value,
    min,
    onChange,
    error,
    disabled,
}: {
    label: string;
    value: string;
    min?: string;
    onChange: (v: string) => void;
    error?: string;
    disabled?: boolean;
}) {
    const id = useId();

    return (
        <Field label={label} htmlFor={id} error={error}>
            <Input
                id={id}
                type="date"
                value={value}
                min={min || today()}
                disabled={disabled}
                required={!disabled}
                onChange={(e) => onChange(e.target.value)}
            />
        </Field>
    );
}

type Leg = { origin: string; destination: string; date: string };

export default function FlightSearchForm({
    criteria,
    airports = {},
    actions,
}: {
    criteria?: SearchCriteria | null;
    airports?: Record<string, Airport>;
    actions?: ReactNode;
}) {
    const { errors } = usePage().props;
    const [trip, setTrip] = useState<SearchCriteria['trip_type']>(
        criteria?.trip_type ?? 'one_way',
    );
    const [legs, setLegs] = useState<Leg[]>(
        criteria?.legs ?? [
            {
                origin: criteria?.origin ?? '',
                destination: criteria?.destination ?? '',
                date: criteria?.depart_date ?? '',
            },
        ],
    );
    const [returnDate, setReturnDate] = useState(criteria?.return_date ?? '');
    const [pax, setPax] = useState<Counts>({
        adults: Number(criteria?.adults ?? 1),
        children: Number(criteria?.children ?? 0),
        infants: Number(criteria?.infants ?? 0),
    });
    const [cabin, setCabin] = useState(criteria?.cabin ?? 'economy');
    const [loading, setLoading] = useState(false);
    const [problem, setProblem] = useState('');

    const setLeg = (index: number, patch: Partial<Leg>) =>
        setLegs((all) =>
            all.map((leg, i) => (i === index ? { ...leg, ...patch } : leg)),
        );
    const changeTrip = (next: string) => {
        setTrip(next as SearchCriteria['trip_type']);
        setLegs((all) =>
            next === 'multi_city'
                ? all.length > 1
                    ? all
                    : [
                          all[0],
                          {
                              origin: all[0].destination,
                              destination: '',
                              date: '',
                          },
                      ]
                : [all[0]],
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (legs.some((l) => !l.origin || !l.destination))
            return setProblem('Choose each airport from the suggestion list.');
        if (legs.some((l) => l.origin === l.destination))
            return setProblem('Departure and destination must be different.');
        setProblem('');

        const common = { trip_type: trip, cabin, ...pax };
        const data =
            trip === 'multi_city'
                ? { ...common, legs }
                : {
                      ...common,
                      origin: legs[0].origin,
                      destination: legs[0].destination,
                      depart_date: legs[0].date,
                      ...(trip === 'round_trip'
                          ? { return_date: returnDate }
                          : {}),
                  };

        router.get('/flights', data, {
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };
    const firstError = Object.values(errors ?? {})[0] as string | undefined;

    return (
        <form onSubmit={submit} className="space-y-4 text-left text-ink">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <RadioGroup
                    name="trip"
                    value={trip}
                    onChange={changeTrip}
                    options={[
                        { value: 'one_way', label: 'One way' },
                        { value: 'round_trip', label: 'Round trip' },
                        { value: 'multi_city', label: 'Multi-city' },
                    ]}
                />
                {actions}
            </div>

            {legs.map((leg, i) => (
                <div
                    key={i}
                    className="grid items-start gap-3 md:grid-cols-[1fr_auto_1fr_11rem_11rem]"
                >
                    <AirportAutocomplete
                        label="From"
                        value={leg.origin}
                        initial={airports[leg.origin]}
                        onChange={(origin) => setLeg(i, { origin })}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="self-end justify-self-center"
                        aria-label="Swap departure and destination"
                        onClick={() =>
                            setLeg(i, {
                                origin: leg.destination,
                                destination: leg.origin,
                            })
                        }
                    >
                        <ArrowLeftRight />
                    </Button>
                    <AirportAutocomplete
                        label="To"
                        value={leg.destination}
                        initial={airports[leg.destination]}
                        onChange={(destination) => setLeg(i, { destination })}
                    />
                    <DatePicker
                        label="Departure"
                        value={leg.date}
                        min={legs[i - 1]?.date}
                        onChange={(date) => setLeg(i, { date })}
                    />
                    {trip === 'multi_city' ? (
                        <Button
                            type="button"
                            variant="ghost"
                            className="self-end"
                            disabled={legs.length <= 2}
                            onClick={() =>
                                setLegs(legs.filter((_, n) => n !== i))
                            }
                        >
                            <Trash2 /> Remove
                        </Button>
                    ) : (
                        <DatePicker
                            label="Return"
                            value={returnDate}
                            min={leg.date}
                            disabled={trip !== 'round_trip'}
                            onChange={setReturnDate}
                        />
                    )}
                </div>
            ))}

            {trip === 'multi_city' && legs.length < 5 && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        setLegs([
                            ...legs,
                            {
                                origin: legs[legs.length - 1].destination,
                                destination: '',
                                date: '',
                            },
                        ])
                    }
                >
                    <Plus /> Add flight
                </Button>
            )}

            <div className="grid gap-3 sm:grid-cols-[14rem_14rem_1fr]">
                <PassengerSelector value={pax} onChange={setPax} />
                <Select
                    aria-label="Cabin class"
                    value={cabin}
                    onChange={(e) => setCabin(e.target.value)}
                    options={[
                        { value: 'economy', label: 'Economy' },
                        { value: 'premium_economy', label: 'Premium economy' },
                        { value: 'business', label: 'Business' },
                        { value: 'first', label: 'First class' },
                    ]}
                />
                <Button
                    type="submit"
                    size="lg"
                    className="h-10 sm:justify-self-end"
                    disabled={loading}
                >
                    {loading ? <Spinner /> : <Search />} Search flights
                </Button>
            </div>

            {(problem || firstError) && (
                <p role="alert" className="text-sm font-medium text-red-600">
                    {problem || firstError}
                </p>
            )}
        </form>
    );
}
