<?php

namespace App\Services\Health;

use App\Models\Hospital;
use App\Services\Location\Haversine;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FaskesService
{
    /**
     * @return list<array{
     *   id: string,
     *   name: string,
     *   type: string,
     *   latitude: float,
     *   longitude: float,
     *   distance_km: float,
     *   address: string|null,
     *   phone: string|null,
     *   source: string,
     *   location_accuracy: string,
     *   kode_rs: string|null,
     *   region: string|null,
     *   facility_class: string|null,
     *   bed_count: int|null
     * }>
     */
    public function nearby(float $latitude, float $longitude, ?int $radiusM = null, ?string $type = null): array
    {
        $radiusM = $radiusM ?? (int) config('jagara_health.faskes.default_radius_m', 5000);
        $maxRadius = (int) config('jagara_health.faskes.max_radius_m', 20000);
        $radiusM = max(500, min($radiusM, $maxRadius));
        $maxResults = (int) config('jagara_health.faskes.max_results', 30);

        // CSV Kemenkes = rumah sakit. Tipe non-hospital: coba Overpass; gagal → [] (bukan 502).
        if ($type !== null && $type !== '' && $type !== 'hospital') {
            return array_slice(
                $this->nearbyFromOverpass($latitude, $longitude, $radiusM, $type, $maxResults),
                0,
                $maxResults
            );
        }

        $items = $this->nearbyFromDatabase($latitude, $longitude, $radiusM, $maxResults);

        if ((bool) config('jagara_health.faskes.overpass_enrich_enabled', true) && $items !== []) {
            $items = $this->enrichCoordsFromOverpass($items, $latitude, $longitude, $radiusM);
        }

        foreach ($items as &$item) {
            unset($item['db_id']);
        }
        unset($item);

        usort($items, static fn ($a, $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($items, 0, $maxResults);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function nearbyFromDatabase(float $latitude, float $longitude, int $radiusM, int $maxResults): array
    {
        $radiusKm = $radiusM / 1000;
        $deltaLat = $radiusKm / 111.0;
        $cosLat = cos(deg2rad($latitude));
        $deltaLon = $cosLat != 0.0 ? $radiusKm / (111.0 * abs($cosLat)) : 180.0;

        $candidates = Hospital::query()
            ->where('is_active', true)
            ->whereBetween('latitude', [$latitude - $deltaLat, $latitude + $deltaLat])
            ->whereBetween('longitude', [$longitude - $deltaLon, $longitude + $deltaLon])
            ->limit(max(100, $maxResults * 5))
            ->get();

        // Juga pertimbangkan yang sudah punya koordinat OSM di luar bbox CSV kasar.
        $osmExtra = Hospital::query()
            ->where('is_active', true)
            ->whereNotNull('latitude_osm')
            ->whereNotNull('longitude_osm')
            ->whereBetween('latitude_osm', [$latitude - $deltaLat, $latitude + $deltaLat])
            ->whereBetween('longitude_osm', [$longitude - $deltaLon, $longitude + $deltaLon])
            ->limit(max(50, $maxResults * 3))
            ->get();

        $byId = [];
        foreach ($candidates->concat($osmExtra) as $hospital) {
            $byId[$hospital->id] = $hospital;
        }

        $items = [];
        foreach ($byId as $hospital) {
            $lat = $hospital->effectiveLatitude();
            $lon = $hospital->effectiveLongitude();
            $distance = Haversine::distanceKm($latitude, $longitude, $lat, $lon);
            if ($distance > $radiusKm) {
                continue;
            }

            $items[] = $this->mapHospital($hospital, $distance);
        }

        usort($items, static fn ($a, $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($items, 0, $maxResults);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichCoordsFromOverpass(array $items, float $latitude, float $longitude, int $radiusM): array
    {
        $osm = $this->nearbyFromOverpass($latitude, $longitude, $radiusM, 'hospital', 50);
        if ($osm === []) {
            return $items;
        }

        foreach ($items as &$item) {
            if (($item['location_accuracy'] ?? '') === 'osm_enriched') {
                continue;
            }

            $best = null;
            $bestScore = 0.0;
            $itemNorm = $this->normalizeName((string) $item['name']);

            foreach ($osm as $candidate) {
                $candNorm = $this->normalizeName((string) $candidate['name']);
                if ($itemNorm === '' || $candNorm === '') {
                    continue;
                }

                similar_text($itemNorm, $candNorm, $percent);
                if ($percent < 55) {
                    continue;
                }

                $coordDistance = Haversine::distanceKm(
                    (float) $item['latitude'],
                    (float) $item['longitude'],
                    (float) $candidate['latitude'],
                    (float) $candidate['longitude']
                );
                // Koordinat CSV bisa meleset jauh; izinkan match nama kuat meski jarak besar.
                if ($percent < 75 && $coordDistance > 15) {
                    continue;
                }

                $score = $percent - min(20, $coordDistance);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $candidate;
                }
            }

            if ($best === null) {
                continue;
            }

            $item['latitude'] = (float) $best['latitude'];
            $item['longitude'] = (float) $best['longitude'];
            $item['distance_km'] = round(
                Haversine::distanceKm($latitude, $longitude, (float) $best['latitude'], (float) $best['longitude']),
                2
            );
            $item['location_accuracy'] = 'osm_enriched';
            $item['source'] = 'Kemenkes + OpenStreetMap';

            if (! empty($item['db_id'])) {
                Hospital::query()->whereKey($item['db_id'])->update([
                    'latitude_osm' => (float) $best['latitude'],
                    'longitude_osm' => (float) $best['longitude'],
                    'coords_source' => 'osm_enriched',
                ]);
            }
        }
        unset($item);

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function nearbyFromOverpass(
        float $latitude,
        float $longitude,
        int $radiusM,
        ?string $type,
        int $maxResults
    ): array {
        $timeout = (int) config('jagara_health.faskes.http_timeout', 20);
        $url = (string) config('jagara_health.faskes.overpass_url');
        $filters = $this->overpassFilters($type);
        $query = "[out:json][timeout:15];(".$filters."(around:{$radiusM},{$latitude},{$longitude}););out center tags {$maxResults};";

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'User-Agent' => 'JAGARA/1.0 (faskes; https://api-jagara.rayakanmomen.com)',
                    'Accept' => 'application/json',
                ])
                ->asForm()
                ->post($url, ['data' => $query]);
        } catch (\Throwable $e) {
            Log::warning('Faskes Overpass exception', ['message' => $e->getMessage()]);

            return [];
        }

        if (! $response->successful()) {
            Log::warning('Faskes Overpass gagal', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            return [];
        }

        $elements = $response->json('elements') ?? [];
        if (! is_array($elements)) {
            return [];
        }

        $items = [];
        foreach ($elements as $el) {
            if (! is_array($el)) {
                continue;
            }
            $lat = $el['lat'] ?? $el['center']['lat'] ?? null;
            $lon = $el['lon'] ?? $el['center']['lon'] ?? null;
            if ($lat === null || $lon === null) {
                continue;
            }
            $tags = is_array($el['tags'] ?? null) ? $el['tags'] : [];
            $name = $tags['name'] ?? $tags['official_name'] ?? 'Fasilitas kesehatan';
            $mappedType = $this->mapType($tags);
            if ($type !== null && $type !== '' && $mappedType !== $type) {
                continue;
            }

            $distance = Haversine::distanceKm($latitude, $longitude, (float) $lat, (float) $lon);
            $items[] = [
                'id' => (string) (($el['type'] ?? 'n').'/'.($el['id'] ?? uniqid('f', true))),
                'name' => (string) $name,
                'type' => $mappedType,
                'latitude' => (float) $lat,
                'longitude' => (float) $lon,
                'distance_km' => round($distance, 2),
                'address' => $this->formatAddress($tags),
                'phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null,
                'source' => 'OpenStreetMap',
                'location_accuracy' => 'osm',
                'kode_rs' => null,
                'region' => null,
                'facility_class' => null,
                'bed_count' => null,
            ];
        }

        usort($items, static fn ($a, $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($items, 0, $maxResults);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapHospital(Hospital $hospital, float $distanceKm): array
    {
        return [
            'id' => 'hospital/'.$hospital->id,
            'db_id' => $hospital->id,
            'name' => $hospital->name,
            'type' => 'hospital',
            'latitude' => $hospital->effectiveLatitude(),
            'longitude' => $hospital->effectiveLongitude(),
            'distance_km' => round($distanceKm, 2),
            'address' => $hospital->address,
            'phone' => $hospital->phone,
            'source' => $hospital->locationAccuracy() === 'osm_enriched'
                ? 'Kemenkes + OpenStreetMap'
                : 'Kemenkes',
            'location_accuracy' => $hospital->locationAccuracy(),
            'kode_rs' => $hospital->kode_rs,
            'region' => $hospital->region,
            'facility_class' => $hospital->facility_class,
            'bed_count' => $hospital->bed_count,
        ];
    }

    private function normalizeName(string $name): string
    {
        $name = mb_strtolower($name);
        $name = preg_replace('/[^a-z0-9\s]/u', ' ', $name) ?? $name;
        $name = preg_replace('/\b(rsud|rsu|rs|rumah sakit|umum|daerah|dr|dokter)\b/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return trim($name);
    }

    private function overpassFilters(?string $type): string
    {
        $nodes = [
            'node["amenity"="hospital"]',
            'node["amenity"="clinic"]',
            'node["amenity"="doctors"]',
            'node["amenity"="dentist"]',
            'node["healthcare"="hospital"]',
            'node["healthcare"="clinic"]',
            'node["healthcare"="centre"]',
            'way["amenity"="hospital"]',
            'way["amenity"="clinic"]',
            'way["amenity"="doctors"]',
            'way["healthcare"="hospital"]',
            'way["healthcare"="clinic"]',
        ];

        if ($type === 'hospital') {
            $nodes = [
                'node["amenity"="hospital"]',
                'node["healthcare"="hospital"]',
                'way["amenity"="hospital"]',
                'way["healthcare"="hospital"]',
            ];
        } elseif ($type === 'clinic') {
            $nodes = [
                'node["amenity"="clinic"]',
                'node["amenity"="doctors"]',
                'node["healthcare"="clinic"]',
                'node["healthcare"="centre"]',
                'way["amenity"="clinic"]',
                'way["amenity"="doctors"]',
            ];
        } elseif ($type === 'puskesmas') {
            $nodes = [
                'node["amenity"="clinic"]',
                'node["healthcare"="centre"]',
                'node["amenity"="doctors"]',
                'way["amenity"="clinic"]',
                'way["healthcare"="centre"]',
            ];
        }

        return implode('', $nodes);
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function mapType(array $tags): string
    {
        $amenity = strtolower((string) ($tags['amenity'] ?? ''));
        $healthcare = strtolower((string) ($tags['healthcare'] ?? ''));
        $name = strtolower((string) ($tags['name'] ?? ''));

        if (str_contains($name, 'puskesmas') || str_contains($name, 'pustu')) {
            return 'puskesmas';
        }
        if ($amenity === 'hospital' || $healthcare === 'hospital') {
            return 'hospital';
        }
        if ($amenity === 'clinic' || $amenity === 'doctors' || in_array($healthcare, ['clinic', 'centre', 'doctor'], true)) {
            return 'clinic';
        }
        if ($amenity === 'dentist' || $healthcare === 'dentist') {
            return 'dentist';
        }

        return 'other';
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function formatAddress(array $tags): ?string
    {
        $parts = array_filter([
            $tags['addr:street'] ?? null,
            $tags['addr:housenumber'] ?? null,
            $tags['addr:village'] ?? $tags['addr:suburb'] ?? null,
            $tags['addr:city'] ?? null,
        ]);

        if ($parts === []) {
            return isset($tags['addr:full']) ? (string) $tags['addr:full'] : null;
        }

        return implode(', ', $parts);
    }
}
