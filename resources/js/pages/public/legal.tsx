import { Head } from '@inertiajs/react';
import { ErrorState } from '@/components/aet/ui';
import PublicShell from '@/pages/public/shell';

// Static legal text. Each entry is { title, sections: [heading, paragraph][] }.
// The keys match the `page` prop sent by Laravel.
const documents = {
    privacy: {
        title: 'Privacy policy',
        sections: [
            [
                'What we collect',
                'Agency account details, passenger names, contact details and passport information needed to make bookings, and payment records.',
            ],
            [
                'How we use it',
                'Only to provide bookings, accounting, support and legal compliance. Passenger data is shared with the airline or supplier that fulfils the booking.',
            ],
            [
                'Protection and retention',
                'Passport numbers are encrypted. Passport details are removed after the retention period that follows travel.',
            ],
        ],
    },
    terms: {
        title: 'Terms and conditions',
        sections: [
            [
                'Accounts',
                'Only approved travel agencies may book. Each agency is responsible for its users.',
            ],
            [
                'Payments',
                'Bookings are paid from a prepaid agency wallet. Deposits are credited after verification.',
            ],
            [
                'Fares and refunds',
                'Fares are confirmed at booking time. Airline fare rules govern changes and refunds. Service fees may be non-refundable.',
            ],
        ],
    },
};

/**
 * Public Privacy / Terms page.
 * `page` chooses which document to show; `content` is editable site text passed on to PublicShell.
 */
export default function Legal({
    page,
    content,
}: {
    page: 'privacy' | 'terms';
    content: Record<string, string>;
}) {
    // Pick the document that matches the page type.
    const document = documents[page];

    return (
        <PublicShell content={content}>
            <Head title={document.title} />
            {/* Page body: title, a draft warning, then one block per section. */}
            <article className="mx-auto max-w-3xl space-y-6 px-4 py-12">
                <h1 className="text-3xl font-bold tracking-tight">
                    {document.title}
                </h1>
                {/* Warning banner. The text itself says the legal copy is a draft and must be reviewed by a lawyer. */}
                <ErrorState message="Draft text. Have a qualified lawyer review and replace it before launch." />
                {/* Loop over the sections; `heading` is also used as the React key. */}
                {document.sections.map(([heading, text]) => (
                    <section key={heading}>
                        <h2 className="text-lg font-semibold">{heading}</h2>
                        <p className="mt-1 text-soft">{text}</p>
                    </section>
                ))}
            </article>
        </PublicShell>
    );
}
