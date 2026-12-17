/**
 * Search page for visitors and agencies. Each provider is requested in parallel,
 * so results appear as they arrive and one failure does not hide the others.
 */
import { Head, usePage } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { FlightResultCard } from '@/components/aet/flight';
import FlightSearchForm from '@/components/aet/flight-search';
import { Field, Select } from '@/components/aet/form';
import { EmptyState, ErrorState, Skeleton } from '@/components/aet/ui';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { formatMoney } from '@/lib/format';
import PublicShell from '@/pages/public/shell';
import type { Airport, Offer, SearchCriteria } from '@/types';

type Props = {
    criteria: SearchCriteria | null;
    airports: Record<string, Airport>;
    providers: { code: string; name: string }[];
    canBook: boolean;
};

const stopsOf = (o: Offer) => Math.max(...o.slices.map((s) => s.stops));
const minutesOf = (o: Offer) =>
    o.slices.reduce((sum, s) => sum + s.durationMinutes, 0);
const kilos = (o: Offer) => Number(/(\d+)\s*kg/i.exec(o.baggage)?.[1] ?? 0);
const hourBand = (value: string) => {
    const hour = Number(value.slice(11, 13));

    return hour < 6
        ? 'night'
        : hour < 12
          ? 'morning'
          : hour < 18
            ? 'afternoon'
            : 'evening';
};
const bands = [
    { value: 'night', label: '00:00 – 05:59' },
    { value: 'morning', label: '06:00 – 11:59' },
    { value: 'afternoon', label: '12:00 – 17:59' },
    { value: 'evening', label: '18:00 – 23:59' },
];
const noFilters = {
    airlines: [] as string[],
    maxPrice: '',
    stops: '',
    departs: '',
    arrives: '',
    hours: '',
    baggage: '',
    refundable: false,
};

function Results({
    criteria,
    providers,
    canBook,
}: Pick<Props, 'providers' | 'canBook'> & { criteria: SearchCriteria }) {
    const [offers, setOffers] = useState<Offer[]>([]);
    const [pending, setPending] = useState(providers.length);
    const [errors, setErrors] = useState<string[]>([]);
    const [filters, setFilters] = useState(noFilters);
    const [sort, setSort] = useState('cheapest');
    const [showFilters, setShowFilters] = useState(false);

    useEffect(() => {
        const controller = new AbortController();
        const query = new URLSearchParams(window.location.search);

        providers.forEach((provider) => {
            query.set('provider', provider.code);
            fetch(`/flights/offers?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then(async (response) => {
                    if (!response.ok)
                        throw new Error(
                            response.status === 429
                                ? 'Too many searches. Wait a minute and try again.'
                                : `${provider.name} could not be searched.`,
                        );

                    return (await response.json()) as {
                        offers: Offer[];
                        error: string | null;
                    };
                })
                .then((result) => {
                    setOffers((all) => [...all, ...result.offers]);
                    if (result.error)
                        setErrors((all) => [...all, result.error as string]);
                    setPending((n) => n - 1);
                })
                .catch((error: Error) => {
                    if (controller.signal.aborted) return;
                    setErrors((all) => [...all, error.message]);
                    setPending((n) => n - 1);
                });
        });

        return () => {
            controller.abort();
            setOffers([]);
            setErrors([]);
            setPending(providers.length);
        };
    }, [providers]);

    // "Best value" balances price against time: each travel hour or stop has a price.
    const scores = useMemo(() => {
        const cheapest = Math.min(...offers.map((o) => o.price.total));
        const fastest = Math.min(...offers.map(minutesOf));

        return new Map(
            offers.map((o) => [
                o.id,
                (o.price.total / cheapest) * 0.65 +
                    (minutesOf(o) / fastest) * 0.25 +
                    stopsOf(o) * 0.05,
            ]),
        );
    }, [offers]);

    const visible = offers
        .filter(
            (o) =>
                (filters.airlines.length === 0 ||
                    filters.airlines.includes(o.airlineName)) &&
                (filters.maxPrice === '' ||
                    o.price.total <= Number(filters.maxPrice)) &&
                (filters.stops === '' || stopsOf(o) <= Number(filters.stops)) &&
                (filters.departs === '' ||
                    hourBand(o.slices[0].departAt) === filters.departs) &&
                (filters.arrives === '' ||
                    hourBand(o.slices[0].arriveAt) === filters.arrives) &&
                (filters.hours === '' ||
                    minutesOf(o) <= Number(filters.hours) * 60) &&
                (filters.baggage === '' ||
                    kilos(o) >= Number(filters.baggage)) &&
                (!filters.refundable || o.refundable),
        )
        .sort((a, b) => {
            if (sort === 'fastest') return minutesOf(a) - minutesOf(b);
            if (sort === 'best')
                return (scores.get(a.id) ?? 0) - (scores.get(b.id) ?? 0);
            if (sort === 'earliest')
                return a.slices[0].departAt.localeCompare(b.slices[0].departAt);
            if (sort === 'latest')
                return b.slices[0].departAt.localeCompare(a.slices[0].departAt);

            return a.price.total - b.price.total;
        });

    const airlines = [...new Set(offers.map((o) => o.airlineName))].sort();
    const prices = offers.map((o) => o.price.total);
    const [min, max] = [Math.min(...prices), Math.max(...prices)];
    const set = (patch: Partial<typeof noFilters>) =>
        setFilters((f) => ({ ...f, ...patch }));
    const select = (
        label: string,
        key: 'stops' | 'departs' | 'arrives' | 'hours' | 'baggage',
        options: { value: string; label: string }[],
    ) => (
        <Field label={label} htmlFor={`f-${key}`}>
            <Select
                id={`f-${key}`}
                placeholder="Any"
                value={filters[key]}
                options={options}
                onChange={(e) => set({ [key]: e.target.value })}
            />
        </Field>
    );

    return (
        <div className="grid items-start gap-4 lg:grid-cols-[15rem_1fr]">
            <Button
                variant="outline"
                className="lg:hidden"
                aria-expanded={showFilters}
                onClick={() => setShowFilters(!showFilters)}
            >
                <SlidersHorizontal /> Filters
            </Button>
            <Card
                className={`space-y-4 p-4 ${showFilters ? '' : 'hidden lg:block'}`}
            >
                <div className="flex items-center justify-between">
                    <h2 className="text-sm font-semibold">Filters</h2>
                    <button
                        type="button"
                        className="cursor-pointer text-xs font-semibold text-brand"
                        onClick={() => setFilters(noFilters)}
                    >
                        Reset
                    </button>
                </div>
                <fieldset className="space-y-2">
                    <legend className="text-sm font-medium">Airlines</legend>
                    {airlines.map((name) => (
                        <label
                            key={name}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={filters.airlines.includes(name)}
                                onChange={(e) =>
                                    set({
                                        airlines: e.target.checked
                                            ? [...filters.airlines, name]
                                            : filters.airlines.filter(
                                                  (a) => a !== name,
                                              ),
                                    })
                                }
                            />
                            {name}
                        </label>
                    ))}
                </fieldset>
                {offers.length > 0 && (
                    <Field
                        label={`Max price: ${formatMoney(filters.maxPrice ? Number(filters.maxPrice) : max, offers[0].currency)}`}
                        htmlFor="f-price"
                    >
                        <input
                            id="f-price"
                            type="range"
                            min={min}
                            max={max}
                            value={filters.maxPrice || max}
                            className="w-full accent-brand"
                            onChange={(e) => set({ maxPrice: e.target.value })}
                        />
                    </Field>
                )}
                {select('Stops', 'stops', [
                    { value: '0', label: 'Direct only' },
                    { value: '1', label: 'Up to 1 stop' },
                ])}
                {select('Departure time', 'departs', bands)}
                {select('Arrival time', 'arrives', bands)}
                {select(
                    'Total duration',
                    'hours',
                    ['6', '10', '15', '24'].map((h) => ({
                        value: h,
                        label: `Up to ${h} hours`,
                    })),
                )}
                {select(
                    'Baggage',
                    'baggage',
                    ['25', '30', '40'].map((k) => ({
                        value: k,
                        label: `${k} kg or more`,
                    })),
                )}
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={filters.refundable}
                        onChange={(e) => set({ refundable: e.target.checked })}
                    />{' '}
                    Refundable only
                </label>
                <p className="text-xs text-soft">
                    Cabin class ({criteria.cabin.replace('_', ' ')}) is chosen
                    in the search form above.
                </p>
            </Card>

            <div className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-soft" aria-live="polite">
                        {visible.length} of {offers.length} results{' '}
                        {pending > 0 && '· still searching…'}
                    </p>
                    <Select
                        aria-label="Sort results"
                        className="w-48"
                        value={sort}
                        onChange={(e) => setSort(e.target.value)}
                        options={[
                            { value: 'cheapest', label: 'Cheapest' },
                            { value: 'fastest', label: 'Fastest' },
                            { value: 'best', label: 'Best value' },
                            { value: 'earliest', label: 'Earliest departure' },
                            { value: 'latest', label: 'Latest departure' },
                        ]}
                    />
                </div>
                {sort === 'best' && (
                    <p className="text-xs text-soft">
                        Best value = 65% price compared with the cheapest, 25%
                        travel time compared with the fastest, plus a penalty
                        per stop.
                    </p>
                )}
                {errors.map((e) => (
                    <ErrorState key={e} message={e} />
                ))}
                {visible.map((o) => (
                    <FlightResultCard
                        key={o.id}
                        offer={o}
                        canBook={canBook}
                        badge={
                            offers.length > 1 && o.price.total === min
                                ? 'Lowest price'
                                : undefined
                        }
                    />
                ))}
                {pending > 0 &&
                    [1, 2, 3].map((n) => (
                        <Card key={n} className="space-y-3 p-4">
                            <Skeleton className="h-5 w-1/3" />
                            <Skeleton className="h-10 w-full" />
                            <Skeleton className="h-4 w-1/2" />
                        </Card>
                    ))}
                {pending === 0 && visible.length === 0 && (
                    <Card>
                        <EmptyState
                            title="No flights to show"
                            text="Try removing a filter or searching another date."
                        />
                    </Card>
                )}
                {pending === 0 && offers.length > 0 && (
                    <p className="text-xs text-soft">
                        Seats and prices are not guaranteed until the fare is
                        revalidated at booking. Durations in demo data ignore
                        time zones.
                    </p>
                )}
            </div>
        </div>
    );
}

export default function FlightsPage({
    criteria,
    airports,
    providers,
    canBook,
}: Props) {
    const { url, props } = usePage();
    const signedIn = Boolean(props.auth.user);

    const body: ReactNode = (
        <>
            <h1 className="text-2xl font-bold tracking-tight">
                Search flights
            </h1>
            <Card className="p-5">
                <FlightSearchForm
                    key={url}
                    criteria={criteria}
                    airports={airports}
                />
            </Card>
            {/* key: a new search starts with clean results. */}
            {criteria ? (
                <Results
                    key={url}
                    criteria={criteria}
                    providers={providers}
                    canBook={canBook}
                />
            ) : (
                <Card>
                    <EmptyState
                        title="Where to next?"
                        text="Fill in the search above to compare fares."
                    />
                </Card>
            )}
        </>
    );

    return (
        <>
            <Head title="Search flights" />
            {signedIn ? (
                <AppLayout>{body}</AppLayout>
            ) : (
                <PublicShell>
                    <div className="mx-auto max-w-6xl space-y-6 px-4 py-8">
                        {body}
                    </div>
                </PublicShell>
            )}
        </>
    );
}
