import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/auth-routes/password';

// `token` and `email` come from the reset link Laravel emailed. `passwordRules` is a hint
// for password managers describing what a valid password looks like.
type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

/** Page where the user chooses a new password after clicking the emailed reset link. */
export default function ResetPassword({ token, email, passwordRules }: Props) {
    return (
        <>
            <Head title="Reset password" />

            {/* Form that sends the new password to the password-update route. */}
            <Form
                {...update.form()}
                // Add the hidden `token` and `email` to the submitted data. They are not form inputs,
                // but Laravel needs them to check the reset link is valid.
                transform={(data) => ({ ...data, token, email })}
                // Clear both password fields after a successful reset.
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        {/* Email (read-only, so the user cannot change who the reset is for). */}
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={email}
                                className="mt-1 block w-full"
                                readOnly
                            />
                            <InputError
                                message={errors.email}
                                className="mt-2"
                            />
                        </div>

                        {/* New password field with its server error. */}
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                className="mt-1 block w-full"
                                autoFocus
                                placeholder="Password"
                                passwordrules={passwordRules}
                            />
                            <InputError message={errors.password} />
                        </div>

                        {/* Password confirmation field; Laravel checks that it matches. */}
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                className="mt-1 block w-full"
                                placeholder="Confirm password"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                message={errors.password_confirmation}
                                className="mt-2"
                            />
                        </div>

                        {/* Submit button, disabled while the request runs. */}
                        <Button
                            type="submit"
                            className="mt-4 w-full"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            Reset password
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

// Title and description shown by the auth layout.
ResetPassword.layout = {
    title: 'Reset password',
    description: 'Please enter your new password below',
};
