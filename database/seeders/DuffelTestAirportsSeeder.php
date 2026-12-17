<?php

namespace Database\Seeders;

use App\Models\Airport;
use Illuminate\Database\Seeder;

/**
 * Adds the airports used by Duffel's sandbox test routes.
 *
 * Safe to run on a database that already has data: it only ADDS airports that are missing
 * (matched by IATA code) and never changes or deletes anything.
 *
 *   php artisan db:seed --class=DuffelTestAirportsSeeder
 */
class DuffelTestAirportsSeeder extends Seeder
{
    public function run(): void
    {
        $airports = [
            ['LHR', 'Heathrow', 'London', 'United Kingdom'],
            ['LGW', 'Gatwick', 'London', 'United Kingdom'],
            ['STN', 'Stansted', 'London', 'United Kingdom'],
            ['LTN', 'Luton', 'London', 'United Kingdom'],
            ['JFK', 'John F. Kennedy International', 'New York', 'United States'],
            ['EWR', 'Newark Liberty International', 'Newark', 'United States'],
            ['PVD', 'T. F. Green International', 'Providence', 'United States'],
            ['DXB', 'Dubai International', 'Dubai', 'United Arab Emirates'],
            ['AMS', 'Schiphol', 'Amsterdam', 'Netherlands'],
            ['BTS', 'M. R. Štefánik Airport', 'Bratislava', 'Slovakia'],
            ['MRU', 'Sir Seewoosagur Ramgoolam International', 'Mauritius', 'Mauritius'],
            ['RAI', 'Praia International', 'Praia', 'Cape Verde'],
            ['SYD', 'Kingsford Smith', 'Sydney', 'Australia'],
            ['KBL', 'Kabul International', 'Kabul', 'Afghanistan'],
            ['IST', 'Istanbul Airport', 'Istanbul', 'Turkey'],
        ];

        foreach ($airports as [$code, $name, $city, $country]) {
            Airport::firstOrCreate(['iata_code' => $code], compact('name', 'city', 'country'));
        }
    }
}
