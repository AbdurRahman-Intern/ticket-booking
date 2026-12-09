/** Types for the data sent by the Laravel controllers. */
export type MoneyValue = { amount: number; currency: string };

export type FieldType =
    | 'text'
    | 'email'
    | 'password'
    | 'number'
    | 'date'
    | 'textarea'
    | 'select'
    | 'checkbox'
    | 'checkboxes'
    | 'file'
    | 'hidden';

export type Option = { value: string; label: string };

export type FieldDef = {
    name: string;
    label: string;
    type: FieldType;
    required?: boolean;
    default?: string | number | boolean | string[] | null;
    options?: Option[];
    help?: string | null;
};

export type ActionDef = {
    label: string;
    url: string;
    method: 'get' | 'post';
    variant: 'default' | 'outline' | 'destructive';
    confirm: string | null;
    fields: FieldDef[];
};

export type Column = {
    key: string;
    label: string;
    type?: 'text' | 'money' | 'status' | 'date' | 'bool' | 'image';
};

export type CellValue = string | number | boolean | null | MoneyValue;

export type Row = {
    id: string | number;
    href?: string;
    cells: Record<string, CellValue>;
    actions?: ActionDef[];
};

export type Paginated = {
    data: Row[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type Airport = {
    iata_code: string;
    name: string;
    city: string;
    country: string;
};

export type Segment = {
    flightNumber: string;
    origin: string;
    destination: string;
    departAt: string;
    arriveAt: string;
    durationMinutes: number;
    layoverMinutes: number;
};

export type Slice = {
    origin: string;
    destination: string;
    departAt: string;
    arriveAt: string;
    durationMinutes: number;
    stops: number;
    segments: Segment[];
};

export type PriceBreakdownData = {
    currency: string;
    fare: number;
    taxes: number;
    supplierFees: number;
    serviceFee: number;
    total: number;
};

export type Offer = {
    id: string;
    supplier: string;
    airlineCode: string;
    airlineName: string;
    cabin: string;
    currency: string;
    baggage: string;
    refundable: boolean;
    fareConditions: string;
    slices: Slice[];
    isDemo: boolean;
    price: PriceBreakdownData;
};

export type SearchCriteria = {
    trip_type: 'one_way' | 'round_trip' | 'multi_city';
    origin?: string;
    destination?: string;
    depart_date?: string;
    return_date?: string;
    legs?: { origin: string; destination: string; date: string }[];
    adults: number | string;
    children?: number | string;
    infants?: number | string;
    cabin: string;
};

export type StatData = {
    label: string;
    value: number | MoneyValue;
    icon: string;
    hint?: string | null;
};
