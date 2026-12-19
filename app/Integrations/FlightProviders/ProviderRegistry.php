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
 *
 * How it fits in the platform: services ask the registry for a provider instead of
 * creating adapters themselves. A supplier row in the database has a "driver" value,
 * and the registry maps that value to the PHP class below.
 */
class ProviderRegistry
{
    /** @var array<string, class-string<FlightProviderInterface>> */
    public const DRIVERS = [
        'mock' => MockFlightProvider::class,
        'duffel' => DuffelProvider::class,
    ];

    /**
     * Providers of all active suppliers, keyed by supplier code. Used for searching.
     *
     * @return array<string, FlightProviderInterface>
     */
    public function active(): array
    {
        $providers = [];

        // Only suppliers an admin has switched on are searched.
        foreach (Supplier::where('is_active', true)->get() as $supplier) {
            // Skip suppliers whose driver has no adapter class installed.
            if (isset(self::DRIVERS[$supplier->driver])) {
                $providers[$supplier->code] = $this->make($supplier);
            }
        }

        return $providers;
    }

    /**
     * Find the provider for one supplier code.
     * Used for existing bookings, even if the supplier was later deactivated
     * (we still must be able to cancel, refund or check an old booking).
     *
     * @param  string  $code  the supplier code stored on the booking
     * @return FlightProviderInterface the adapter for that supplier
     *
     * @throws BusinessException when the supplier is unknown or has no adapter
     */
    public function for(string $code): FlightProviderInterface
    {
        // Note: no is_active filter here, on purpose (see above).
        $supplier = Supplier::where('code', $code)->first();

        if (! $supplier || ! isset(self::DRIVERS[$supplier->driver])) {
            throw new BusinessException('No integration is installed for this supplier.');
        }

        return $this->make($supplier);
    }

    /**
     * Create the adapter object for a supplier record.
     *
     * @param  Supplier  $supplier  the supplier row
     * @return FlightProviderInterface a ready-to-use adapter
     */
    private function make(Supplier $supplier): FlightProviderInterface
    {
        // Real adapters extend AbstractHttpProvider and receive the supplier record.
        // app()->make lets Laravel build the class and fill in any other dependencies.
        return app()->make(self::DRIVERS[$supplier->driver], ['supplier' => $supplier]);
    }
}
