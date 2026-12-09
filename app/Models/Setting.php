<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Simple key/value settings edited by the platform owner. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    public const DEFAULTS = [
        'hero_title' => 'Your Gateway to Smarter Flight Booking',
        'hero_text' => 'Connect with multiple airlines, compare flight options, and experience a faster, smarter, and more reliable travel booking platform.',
        'about_text' => 'AET Tickets, by Afghan Etimad Travel Agency, is a B2B booking platform built for professional travel agencies.',
        'contact_email' => 'info@example.com',
        'contact_phone' => '+93 000 000 000',
        'contact_address' => 'Kabul, Afghanistan',
        'facebook_url' => '',
        'instagram_url' => '',
        'linkedin_url' => '',
        'public_search_enabled' => '1',
        'payment_methods' => 'Bank transfer, Cash, Money transfer service, Other',
    ];

    /** @return array<string, string> every setting, falling back to the default */
    public static function allValues(): array
    {
        return array_merge(self::DEFAULTS, self::query()->pluck('value', 'key')->map(fn ($v) => (string) $v)->all());
    }

    public static function value(string $key): string
    {
        return self::allValues()[$key] ?? '';
    }

    /** @return list<string> */
    public static function paymentMethods(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', self::value('payment_methods')))));
    }
}
