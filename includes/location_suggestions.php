<?php
require_once __DIR__ . '/../config/bootstrap.php';

function ridesync_location_normalize_query($query) {
    $query = preg_replace('/\s+/', ' ', trim((string) $query));
    return substr($query, 0, 160);
}

function ridesync_location_local_places() {
    // Kept as an empty array for backward compatibility with callers.
    // All suggestions are now resolved in real time via live geocoding providers.
    return [];
}

function ridesync_location_popular_suggestions($limit = 8) {
    return [];
}

function ridesync_location_local_suggestions($query, $limit = 8) {
    return [];
}

function ridesync_location_format_provider_short_name($item) {
    $addr = is_array($item['address'] ?? null) ? $item['address'] : [];
    $primary = '';
    foreach (['amenity', 'building', 'university', 'college', 'station', 'aeroway', 'attraction', 'mall', 'hospital', 'neighbourhood', 'suburb', 'village', 'town', 'city'] as $key) {
        if (!empty($addr[$key])) {
            $primary = (string) $addr[$key];
            break;
        }
    }

    if ($primary === '' && !empty($item['name'])) {
        $primary = (string) $item['name'];
    }

    $area = '';
    foreach (['suburb', 'town', 'city', 'county', 'state_district'] as $key) {
        if (!empty($addr[$key]) && strcasecmp((string) $addr[$key], $primary) !== 0) {
            $area = (string) $addr[$key];
            break;
        }
    }

    if ($primary !== '' && $area !== '') {
        return $primary . ', ' . $area;
    }

    $display = (string) ($item['display_name'] ?? '');
    if ($display !== '') {
        $parts = array_slice(array_map('trim', explode(',', $display)), 0, 2);
        return implode(', ', array_filter($parts));
    }

    return $primary;
}

function ridesync_location_fetch_url($url) {
    $userAgent = ridesync_env('RIDESYNC_LOCATION_USER_AGENT', 'RideSync-Campus-Transit/1.0 (+https://ridesync-app-40wq.onrender.com)');
    $timeout = max(1, ridesync_env_int('RIDESYNC_LOCATION_TIMEOUT_SECONDS', 4));

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status >= 200 && $status < 300 ? $body : false;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'header' => "Accept: application/json\r\nUser-Agent: " . $userAgent . "\r\n",
        ],
    ]);

    return @file_get_contents($url, false, $context);
}

/**
 * Real-time Photon (Komoot/OSM) geocoder — fast typeahead biased near Mangaluru/Karnataka.
 */
function ridesync_location_photon_suggestions($query, $limit = 8) {
    $url = 'https://photon.komoot.io/api/?q=' . rawurlencode($query)
        . '&limit=' . (int) $limit
        . '&lat=12.9141&lon=74.8560&lang=en';

    $body = ridesync_location_fetch_url($url);
    if (!is_string($body) || $body === '') {
        return [];
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded) || empty($decoded['features']) || !is_array($decoded['features'])) {
        return [];
    }

    $results = [];
    foreach ($decoded['features'] as $feature) {
        $coords = $feature['geometry']['coordinates'] ?? null;
        $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        if (!is_array($coords) || count($coords) < 2) {
            continue;
        }

        $country = strtolower((string) ($props['countrycode'] ?? ''));
        if ($country !== '' && $country !== 'in') {
            continue;
        }

        $lon = (string) $coords[0];
        $lat = (string) $coords[1];
        $name = trim((string) ($props['name'] ?? $props['street'] ?? $props['city'] ?? ''));
        $city = trim((string) ($props['city'] ?? $props['town'] ?? $props['county'] ?? $props['district'] ?? ''));
        $state = trim((string) ($props['state'] ?? ''));

        $shortParts = array_values(array_unique(array_filter([$name, $city], fn($p) => $p !== '')));
        $fullParts = array_values(array_unique(array_filter([
            $name,
            trim((string) ($props['street'] ?? '')),
            trim((string) ($props['district'] ?? '')),
            $city,
            $state,
            trim((string) ($props['country'] ?? '')),
        ], fn($p) => $p !== '')));

        if (empty($fullParts)) {
            continue;
        }

        $shortName = !empty($shortParts) ? implode(', ', $shortParts) : $fullParts[0];
        $displayName = implode(', ', $fullParts);

        $results[] = [
            'display_name' => $displayName,
            'short_name' => $shortName,
            'subtitle' => $displayName,
            'lat' => $lat,
            'lon' => $lon,
            'source' => 'live_photon',
        ];
    }

    return $results;
}

/**
 * Real-time OpenStreetMap Nominatim geocoder fallback.
 */
function ridesync_location_provider_suggestions($query, $limit = 8) {
    $query = ridesync_location_normalize_query($query);
    if (strlen($query) < 2) {
        return [];
    }

    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ridesync_live_loc_' . md5(strtolower($query) . '|' . (int) $limit) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 900)) {
        $cached = @json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return $cached;
        }
    }

    // Try Photon first for fast real-time typeahead autocomplete
    $searchQuery = preg_replace('/\bsdmit\b/i', 'SDM Institute of Technology', $query);
    $results = ridesync_location_photon_suggestions($searchQuery, $limit);

    // Fallback/supplement with Nominatim if Photon returned few results
    if (count($results) < 3) {
        $baseUrl = rtrim((string) ridesync_env('RIDESYNC_LOCATION_PROVIDER_URL', 'https://nominatim.openstreetmap.org/search'), '?');
        $url = $baseUrl . '?format=jsonv2&addressdetails=1&limit=' . (int) $limit
            . '&countrycodes=in&q=' . rawurlencode($searchQuery);
        $body = ridesync_location_fetch_url($url);
        if (is_string($body) && $body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (empty($item['display_name']) || !isset($item['lat'], $item['lon'])) {
                        continue;
                    }
                    $shortName = ridesync_location_format_provider_short_name($item);
                    $results[] = [
                        'display_name' => (string) $item['display_name'],
                        'short_name' => $shortName !== '' ? $shortName : (string) $item['display_name'],
                        'subtitle' => (string) $item['display_name'],
                        'lat' => (string) $item['lat'],
                        'lon' => (string) $item['lon'],
                        'source' => 'live_nominatim',
                    ];
                }
            }
        }
    }

    if (!empty($results)) {
        @file_put_contents($cacheFile, json_encode($results));
    }

    return $results;
}

function ridesync_location_suggestions($query, $limit = 8) {
    $limit = max(1, min(12, (int) $limit));
    $query = ridesync_location_normalize_query($query);
    if (strlen($query) < 2) {
        return [];
    }

    $provider = ridesync_location_provider_suggestions($query, $limit);
    $merged = [];
    $seenNames = [];
    $seenCoords = [];

    foreach ($provider as $suggestion) {
        $nameKey = strtolower(trim((string) ($suggestion['short_name'] ?? $suggestion['display_name'])));
        if ($nameKey === '' || isset($seenNames[$nameKey])) {
            continue;
        }

        $coordKey = null;
        if (isset($suggestion['lat'], $suggestion['lon']) && is_numeric($suggestion['lat']) && is_numeric($suggestion['lon'])) {
            $coordKey = round((float) $suggestion['lat'], 3) . ',' . round((float) $suggestion['lon'], 3);
            if (isset($seenCoords[$coordKey])) {
                continue;
            }
        }

        $seenNames[$nameKey] = true;
        if ($coordKey !== null) {
            $seenCoords[$coordKey] = true;
        }
        $merged[] = $suggestion;
        if (count($merged) >= $limit) {
            break;
        }
    }

    return $merged;
}
?>
