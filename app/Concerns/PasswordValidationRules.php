<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * Shared password validation rules for forms (registration, reset, change password).
 * Not part of the money flow; it only keeps password rules in one place.
 */
trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        // Required text that meets the app's default password strength and matches the "confirmation" field.
        return ['required', 'string', Password::default(), 'confirmed'];
    }

    /**
     * Get the validation rules used to validate the current password.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function currentPasswordRules(): array
    {
        // 'current_password' checks it against the signed-in user's real password.
        return ['required', 'string', 'current_password'];
    }
}
