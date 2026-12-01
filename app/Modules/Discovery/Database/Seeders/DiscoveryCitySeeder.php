<?php

namespace App\Modules\Discovery\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the cities of Latin America (BO, AR, BR, CL, CO, EC, MX, PY, PE, UY, VE and Central
 * America), Italy and Spain from Database/Data/cities.csv.gz
 * (GeoNames cities500 downloaded 2026-12-01 + Bolivian administrative seats, local names, CC BY 4.0).
 * Idempotent: rows are upserted by geoname_id, so it can be re-run safely.
 */
class DiscoveryCitySeeder extends Seeder
{
    public const FILE = __DIR__.'/../Data/cities.csv.gz';

    public function run(): void
    {
        $handle = gzopen(self::FILE, 'r');
        if ($handle === false) {
            throw new RuntimeException('Cannot open '.self::FILE);
        }
        $header = fgetcsv($handle, escape: '\\');
        $batch = [];
        $total = 0;
        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            if (count($row) !== count($header)) {
                continue;
            }
            $r = array_combine($header, $row);
            $batch[] = [
                'country_code' => $r['country'], 'geoname_id' => (int) $r['geoname_id'], 'name' => $r['name'], 'ascii_name' => $r['ascii_name'],
                'region' => $r['region'] !== '' ? $r['region'] : null, 'latitude' => (float) $r['latitude'], 'longitude' => (float) $r['longitude'],
                'population' => (int) $r['population'],
            ];
            if (count($batch) === 1000) {
                $total += $this->flush($batch);
            }
        }
        gzclose($handle);
        $total += $this->flush($batch);
        $this->command?->info("Discovery cities seeded: {$total}");
    }

    /** @param list<array<string, mixed>> $batch */
    private function flush(array &$batch): int
    {
        if (! $batch) {
            return 0;
        }
        DB::table('discovery_cities')->upsert($batch, ['geoname_id'], ['country_code', 'name', 'ascii_name', 'region', 'latitude', 'longitude', 'population']);
        $count = count($batch);
        $batch = [];

        return $count;
    }
}
