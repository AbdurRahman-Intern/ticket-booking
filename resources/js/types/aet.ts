/** Types for the data sent by the Laravel controllers. */
/** Money as sent by Laravel: `amount` is in minor units (cents), so 12345 means 123.45. */
export type MoneyValue = { amount: number; currency: string };

/** The kinds of form input the generic form builder (components/aet/form.tsx) can draw. */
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

/** One choice in a select list or a group of checkboxes. `value` is sent, `label` is shown. */
export type Option = { value: string; label: string };

/** Describes one form field. The server sends these so forms can be built without custom code. */
export type FieldDef = {
    name: string;
    label: string;
    type: FieldType;
    required?: boolean;
    default?: string | number | boolean | string[] | null;
    options?: Option[];
    help?: string | null;
};

/** A button/action on a table row. Can open a small form (`fields`) and ask for confirmation. */
export type ActionDef = {
    label: string;
    url: string;
    method: 'get' | 'post';
    variant: 'default' | 'outline' | 'destructive';
    confirm: string | null;
    fields: FieldDef[];
};

/** One table column. `key` matches a key in Row.cells; `type` decides how the cell is drawn. */
export type Column = {
    key: string;
    label: string;
    type?: 'text' | 'money' | 'status' | 'date' | 'bool' | 'image';
};

/** Anything a table cell can hold. */
export type CellValue = string | number | boolean | null | MoneyValue;

/** One table row: an id, an optional link to open it, its cell values and optional actions. */
export type Row = {
    id: string | number;
    href?: string;
    cells: Record<string, CellValue>;
    actions?: ActionDef[];
};

/** A page of table rows in Laravel's pagination format (see the Paginated JSON response). */
export type Paginated = {
    data: Row[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** An airport as returned by the airport search (used by the autocomplete). */
export type Airport = {
    iata_code: string;
    name: string;
    city: string;
    country: string;
};

/** One flight leg between two airports. `layoverMinutes` is the wait AFTER landing, before the next one. */
export type Segment = {
    flightNumber: string;
    origin: string;
    destination: string;
    departAt: string;
    arriveAt: string;
    durationMinutes: number;
    layoverMinutes: number;
};

/** One direction of a trip (for example outbound). Made of one or more segments. */
export type Slice = {
    origin: string;
    destination: string;
    departAt: string;
    arriveAt: string;
    durationMinutes: number;
    stops: number;
    segments: Segment[];
};

/** Price split into parts, all in minor units (cents) of `currency`. `total` is what is charged. */
export type PriceBreakdownData = {
    currency: string;
    fare: number;
    taxes: number;
    supplierFees: number;
    serviceFee: number;
    total: number;
};

/** One flight offer shown as a result card. `slices` has one item per direction of travel. */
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

/** The search values the user submitted. Counts may be strings because they come from the URL. */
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

/** One summary tile on a dashboard (label, number or money value, icon name, small hint). */
export type StatData = {
    label: string;
    value: number | MoneyValue;
    icon: string;
    hint?: string | null;
};
