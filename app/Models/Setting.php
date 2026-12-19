<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Simple key/value settings edited by the platform owner (texts, contact details, payment methods).
 * Not part of the money flow, except that the payment methods list feeds the deposit form.
 */
class Setting extends Model
{
    // The setting name ("key") is the primary key, as text, so there is no auto-increment id
    // and no created_at/updated_at columns. Settings are written only by the platform owner.
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /** Values used when a setting has not been saved in the database yet. */
    public const DEFAULTS = [
        'hero_title' => 'Your Gateway to Smarter Flight Booking',
        'hero_text' => 'Connect with multiple airlines, compare flight options, and experience a faster, smarter, and more reliable travel booking platform.',
        'about_text' => 'ATAFlights, by Afghan Travel Agency, is a B2B booking platform built for professional travel agencies.',
        'contact_email' => 'info@example.com',
        'contact_phone' => '+93 000 000 000',
        'contact_address' => 'Kabul, Afghanistan',
        'facebook_url' => '',
        'instagram_url' => '',
        'linkedin_url' => '',
        'public_search_enabled' => '1',
        'payment_methods' => 'Bank transfer, Cash, Money transfer service, Other',
    ];

    /**
     * Get every setting as key => value.
     *
     * @return array<string, string> every setting, falling back to the default
     */
    public static function allValues(): array
    {
        // Saved values come after the defaults in array_merge, so they win over the defaults.
        return array_merge(self::DEFAULTS, self::query()->pluck('value', 'key')->map(fn ($v) => (string) $v)->all());
    }

    /**
     * Get one setting by name.
     *
     * @param  string  $key  the setting name, e.g. "contact_email"
     * @return string the value, or an empty string if the setting does not exist
     */
    public static function value(string $key): string
    {
        return self::allValues()[$key] ?? '';
    }

    /**
     * The payment methods offered on the deposit form, from the comma-separated setting.
     *
     * @return list<string> the method names without extra spaces or empty items
     */
    public static function paymentMethods(): array
    {
        // Split "A, B, C" on commas, trim spaces, drop empty pieces and renumber the list.
        return array_values(array_filter(array_map('trim', explode(',', self::value('payment_methods')))));
    }
}
