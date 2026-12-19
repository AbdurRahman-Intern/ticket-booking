// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/auth-routes';
import { send } from '@/auth-routes/verification';

/**
 * Shown to a logged-in user whose email is not verified yet.
 * `status` is a flash message from Laravel ("verification-link-sent" after a resend).
 */
export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Email verification" />

            {/* Success note, only visible right after a new link was emailed. */}
            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    A new verification link has been sent to the email address
                    you provided during registration.
                </div>
            )}

            {/* Form that POSTs to the "resend verification email" route; `processing` is true while sending. */}
            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        {/* Resend button, disabled while the request is running to stop double clicks. */}
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Resend verification email
                        </Button>

                        {/* Lets the user log out instead (for example if they used the wrong email). */}
                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Log out
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

// Title and description are shown by the auth layout (layouts/auth-layout.tsx), not by this page.
VerifyEmail.layout = {
    title: 'Email verification',
    description:
        'Please verify your email address by clicking on the link we just emailed to you.',
};
