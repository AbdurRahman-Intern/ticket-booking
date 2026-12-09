/** A single, widely spaced input for 6-digit authentication codes. */
import type { ReactNode } from 'react';
import { Input } from './input';

type Props = {
    id?: string;
    name?: string;
    maxLength: number;
    value?: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    autoFocus?: boolean;
    children?: ReactNode;
};

export function InputOTP({
    onChange,
    maxLength,
    children: _slots,
    ...props
}: Props) {
    return (
        <Input
            {...props}
            inputMode="numeric"
            autoComplete="one-time-code"
            aria-label="Authentication code"
            maxLength={maxLength}
            onChange={(event) =>
                onChange(event.target.value.replace(/\D/g, ''))
            }
            className="max-w-56 text-center text-lg tracking-[0.5em]"
        />
    );
}
// The setup screens describe the code as groups and slots; one input covers both.
export function InputOTPGroup(_props: { children?: ReactNode }) {
    return null;
}
export function InputOTPSlot(_props: { index: number }) {
    return null;
}
