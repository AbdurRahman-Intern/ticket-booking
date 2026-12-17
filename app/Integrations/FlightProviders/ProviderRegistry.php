<?php

namespace App\Integrations\FlightProviders;

use App\Contracts\FlightProviderInterface;
use App\Exceptions\BusinessException;
use App\Integrations\FlightProviders\Duffel\DuffelProvider;
use App\Integrations\FlightProviders\Mock\MockFlightProvider;
use App\Models\Supplier;

/**
 * The single place that knows which adapter class handles which supplier.
 * To add a real provider: write the adapter, then add one line to DRIVERS.
 */
class ProviderRegistry
{
    /** @var array<string, class-string<FlightProviderInterface>> */
    public const DRIVERS = [
        'mock' => MockFlightProvider::class,
        'duffel' => DuffelProvider::class,
    ];

    /** Providers of all active suppliers, keyed by supplier code. @return array<string, FlightProviderInterface> */
    public function active(): array
    {
        $providers = [];

        foreach (Supplier::where('is_active', true)->get() as $supplier) {
            if (isset(self::DRIVERS[$supplier->driver])) {
                $providers[$supplier->code] = $this->make($supplier);
            }
        }

        return $providers;
    }

    /** Used for existing bookings, even if the supplier was later deactivated. */
    public function for(string $code): FlightProviderInterface
    {
        $supplier = Supplier::where('code', $code)->first();

        if (! $supplier || ! isset(self::DRIVERS[$supplier->driver])) {
            throw new BusinessException('No integration is installed for this supplier.');
        }

        return $this->make($supplier);
    }

    private function make(Supplier $supplier): FlightProviderInterface
    {
        // Real adapters extend AbstractHttpProvider and receive the supplier record.
        return app()->make(self::DRIVERS[$supplier->driver], ['supplier' => $supplier]);
    }
}
