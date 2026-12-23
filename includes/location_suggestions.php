<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/college_suggestions.php';

function ridesync_location_local_places() {
    return [
        // Campus & Primary Student Hubs
        ['display_name' => 'SDMIT Campus, Ujire, Karnataka, India', 'short_name' => 'SDMIT Campus, Ujire', 'aliases' => 'sdm institute of technology ujjire engineering college', 'lat' => '13.3420', 'lon' => '75.2376', 'source' => 'local', 'popular' => true],
        ['display_name' => 'Ujire Bus Stand, Ujire, Karnataka, India', 'short_name' => 'Ujire Bus Stand', 'aliases' => 'ujire ksrtc bus stop', 'lat' => '13.3339', 'lon' => '75.2367', 'source' => 'local', 'popular' => true],
        ['display_name' => 'SDM College, Ujire, Karnataka, India', 'short_name' => 'SDM College, Ujire', 'aliases' => 'sri dharmasthala manjunatheshwara college sdmc ujire', 'lat' => '13.3372', 'lon' => '75.2345', 'source' => 'local', 'popular' => false],
        ['display_name' => 'SDM Hospital, Ujire, Karnataka, India', 'short_name' => 'SDM Hospital, Ujire', 'aliases' => 'sdm multispeciality hospital ujire', 'lat' => '13.3358', 'lon' => '75.2389', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Dharmasthala Bus Stand, Karnataka, India', 'short_name' => 'Dharmasthala Bus Stand', 'aliases' => 'dharmasthala temple manjunatha', 'lat' => '12.9498', 'lon' => '75.3789', 'source' => 'local', 'popular' => true],

        // Mangaluru Major Transit Hubs
        ['display_name' => 'Mangalore Central Railway Station, Mangaluru, Karnataka, India', 'short_name' => 'Mangalore Central Railway Station', 'aliases' => 'mangaluru central train station mlore', 'lat' => '12.8654', 'lon' => '74.8424', 'source' => 'local', 'popular' => true],
        ['display_name' => 'Mangalore Junction Railway Station, Kankanady, Karnataka, India', 'short_name' => 'Mangalore Junction Railway Station', 'aliases' => 'mangaluru junction kankanady train station mlore', 'lat' => '12.8560', 'lon' => '74.8589', 'source' => 'local', 'popular' => true],
        ['display_name' => 'Mangaluru International Airport, Bajpe, Karnataka, India', 'short_name' => 'Mangaluru International Airport', 'aliases' => 'mangalore airport bajpe ixe mlore', 'lat' => '12.9613', 'lon' => '74.8901', 'source' => 'local', 'popular' => true],
        ['display_name' => 'KSRTC Bus Stand, Bejai, Mangaluru, Karnataka, India', 'short_name' => 'KSRTC Bus Stand, Bejai', 'aliases' => 'mangalore ksrtc bus station bejai lalbagh', 'lat' => '12.8843', 'lon' => '74.8431', 'source' => 'local', 'popular' => true],
        ['display_name' => 'State Bank Bus Stand, Mangaluru, Karnataka, India', 'short_name' => 'State Bank Bus Stand', 'aliases' => 'mangalore state bank city bus stand', 'lat' => '12.8698', 'lon' => '74.8428', 'source' => 'local', 'popular' => false],

        // Mangaluru City Landmarks
        ['display_name' => 'Hampankatta, Mangaluru, Karnataka, India', 'short_name' => 'Hampankatta', 'aliases' => 'mangalore city center clock tower', 'lat' => '12.8700', 'lon' => '74.8436', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Jyothi Circle, Balmatta, Mangaluru, Karnataka, India', 'short_name' => 'Jyothi Circle', 'aliases' => 'ambedkar circle balmatta mangalore', 'lat' => '12.8746', 'lon' => '74.8482', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Pumpwell Circle, Mangaluru, Karnataka, India', 'short_name' => 'Pumpwell Circle', 'aliases' => 'mahaveer circle pumpwell mangalore', 'lat' => '12.8686', 'lon' => '74.8685', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Kadri Park, Kadri, Mangaluru, Karnataka, India', 'short_name' => 'Kadri Park', 'aliases' => 'kadri hills mangalore', 'lat' => '12.8886', 'lon' => '74.8554', 'source' => 'local', 'popular' => false],
        ['display_name' => 'City Centre Mall, KS Rao Road, Mangaluru, Karnataka, India', 'short_name' => 'City Centre Mall', 'aliases' => 'city center mall mangalore shopping', 'lat' => '12.8709', 'lon' => '74.8414', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Forum Fiza Mall, Pandeshwar, Mangaluru, Karnataka, India', 'short_name' => 'Forum Fiza Mall', 'aliases' => 'fiza by nexus pandeshwar mangalore mall', 'lat' => '12.8594', 'lon' => '74.8380', 'source' => 'local', 'popular' => false],
        ['display_name' => 'KMC Hospital, Jyothi, Mangaluru, Karnataka, India', 'short_name' => 'KMC Hospital, Jyothi', 'aliases' => 'kasturba medical college hospital mangalore', 'lat' => '12.8732', 'lon' => '74.8473', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Lalbagh, Mangaluru, Karnataka, India', 'short_name' => 'Lalbagh', 'aliases' => 'pvs kalakunj mangalore', 'lat' => '12.8819', 'lon' => '74.8418', 'source' => 'local', 'popular' => false],

        // Major Colleges & Universities (with coordinates)
        ['display_name' => 'NITK Surathkal, Mangaluru, Karnataka, India', 'short_name' => 'NITK Surathkal', 'aliases' => 'national institute of technology karnataka surathkal beach', 'lat' => '13.0108', 'lon' => '74.7943', 'source' => 'local', 'popular' => true],
        ['display_name' => 'St Aloysius College, Mangaluru, Karnataka, India', 'short_name' => 'St Aloysius College', 'aliases' => 'aloysius university lighthouse hill mangalore', 'lat' => '12.8729', 'lon' => '74.8440', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Sahyadri College of Engineering and Management, Adyar, Mangaluru, Karnataka, India', 'short_name' => 'Sahyadri College, Adyar', 'aliases' => 'scem adyar mangalore engineering', 'lat' => '12.8878', 'lon' => '74.9243', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Mangalore University, Konaje, Karnataka, India', 'short_name' => 'Mangalore University, Konaje', 'aliases' => 'mangalagangothri konaje university', 'lat' => '12.8157', 'lon' => '74.9256', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Yenepoya University, Deralakatte, Mangaluru, Karnataka, India', 'short_name' => 'Yenepoya University, Deralakatte', 'aliases' => 'yenepoya medical college deralakatte', 'lat' => '12.8123', 'lon' => '74.8832', 'source' => 'local', 'popular' => false],
        ['display_name' => 'St Joseph Engineering College, Vamanjoor, Mangaluru, Karnataka, India', 'short_name' => 'St Joseph Engineering College', 'aliases' => 'sjec vamanjoor mangalore', 'lat' => '12.9102', 'lon' => '74.8994', 'source' => 'local', 'popular' => false],
        ['display_name' => 'MITE - Mangalore Institute of Technology and Engineering, Moodbidri, Karnataka, India', 'short_name' => 'MITE, Moodbidri', 'aliases' => 'moodabidri engineering college mite', 'lat' => '13.0496', 'lon' => '74.9660', 'source' => 'local', 'popular' => false],

        // Regional Towns
        ['display_name' => 'Belthangady Bus Stand, Dakshina Kannada, Karnataka, India', 'short_name' => 'Belthangady', 'aliases' => 'belthangady town bus stand', 'lat' => '12.9901', 'lon' => '75.2764', 'source' => 'local', 'popular' => false],
        ['display_name' => 'B.C. Road, Bantwal, Karnataka, India', 'short_name' => 'B.C. Road, Bantwal', 'aliases' => 'bc road bantwal cross junction', 'lat' => '12.8806', 'lon' => '75.0211', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Puttur Bus Stand, Dakshina Kannada, Karnataka, India', 'short_name' => 'Puttur', 'aliases' => 'puttur town ksrtc bus stand', 'lat' => '12.7596', 'lon' => '75.2030', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Moodbidri Bus Stand, Dakshina Kannada, Karnataka, India', 'short_name' => 'Moodbidri', 'aliases' => 'moodabidri alvas bus stand', 'lat' => '13.0672', 'lon' => '74.9949', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Karkala Bus Stand, Udupi, Karnataka, India', 'short_name' => 'Karkala', 'aliases' => 'karkala town bus stand', 'lat' => '13.2151', 'lon' => '74.9964', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Surathkal, Mangaluru, Karnataka, India', 'short_name' => 'Surathkal', 'aliases' => 'surathkal town railway station', 'lat' => '13.0068', 'lon' => '74.7945', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Manipal, Udupi, Karnataka, India', 'short_name' => 'Manipal', 'aliases' => 'mit manipal tiger circle udupi', 'lat' => '13.3525', 'lon' => '74.7928', 'source' => 'local', 'popular' => false],
        ['display_name' => 'Udupi Bus Stand, Udupi, Karnataka, India', 'short_name' => 'Udupi', 'aliases' => 'udupi town krishna temple service bus stand', 'lat' => '13.3409', 'lon' => '74.7421', 'source' => 'local', 'popular' => false],
    ];
}

function ridesync_location_normalize_query($query) {
    $query = preg_replace('/\s+/', ' ', trim((string) $query));
    return substr($query, 0, 160);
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

function ridesync_location_text_variants($value) {
    $base = strtolower(trim((string) $value));
    $replacements = [
        'mangalore' => 'mangaluru',
        'mangaluru' => 'mangalore',
        'mlore' => 'mangaluru',
        'bangalore' => 'bengaluru',
        'bengaluru' => 'bangalore',
        'blr' => 'bengaluru',
        'moodbidri' => 'moodabidri',
        'moodabidri' => 'moodbidri',
        'sdmit' => 'sdm institute of technology',
        'bc road' => 'b.c. road',
        'b.c. road' => 'bc road',
        'nitk' => 'nitk surathkal',
    ];

    $variants = [$base];
    foreach ($replacements as $from => $to) {
        if (strpos($base, $from) !== false) {
            $variants[] = str_replace($from, $to, $base);
        }
    }

    return array_values(array_unique($variants));
}

function ridesync_location_score($label, $query, $aliases = '') {
    $searchable = trim($label . ' ' . $aliases);
    $labelVariants = ridesync_location_text_variants($label);
    $searchVariants = ridesync_location_text_variants($searchable);
    $queryVariants = ridesync_location_text_variants($query);
    $rawQueryLower = strtolower(trim((string) $query));
    $rawTokens = array_values(array_filter(preg_split('/[\s,.-]+/', $rawQueryLower), fn($t) => strlen($t) >= 2));
    $bestScore = 0;

    foreach ($queryVariants as $queryLower) {
        if ($queryLower === '') {
            continue;
        }

        foreach ($labelVariants as $labelLower) {
            if ($labelLower === $queryLower) {
                $bestScore = max($bestScore, 1000);
            } elseif (strpos($labelLower, $queryLower) === 0) {
                $bestScore = max($bestScore, 850);
            } elseif (strpos($labelLower, $queryLower) !== false) {
                $bestScore = max($bestScore, 680);
            }
        }

        foreach ($searchVariants as $variant) {
            if ($bestScore < 600 && strpos($variant, $queryLower) !== false) {
                $bestScore = max($bestScore, 580);
            }
        }
    }

    if (!empty($rawTokens)) {
        foreach ($searchVariants as $variant) {
            $matched = 0;
            $score = 0;
            foreach ($rawTokens as $token) {
                if (strpos($variant, $token) !== false) {
                    $matched++;
                    $score += 120;
                }
            }
            if ($matched === count($rawTokens)) {
                $score += 180;
            }
            if ($matched > 0) {
                $bestScore = max($bestScore, $score);
            }
        }
    }

    return $bestScore;
}

function ridesync_location_popular_suggestions($limit = 8) {
    $limit = max(1, min(12, (int) $limit));
    $popular = [];
    foreach (ridesync_location_local_places() as $place) {
        if (!empty($place['popular'])) {
            $popular[] = [
                'display_name' => $place['display_name'],
                'short_name' => $place['short_name'] ?? $place['display_name'],
                'subtitle' => $place['display_name'],
                'lat' => $place['lat'],
                'lon' => $place['lon'],
                'source' => 'popular',
            ];
        }
        if (count($popular) >= $limit) {
            break;
        }
    }

    return $popular;
}

function ridesync_location_local_suggestions($query, $limit = 8) {
    $query = ridesync_location_normalize_query($query);
    if (strlen($query) < 2) {
        return [];
    }

    $places = ridesync_location_local_places();
    $existingShort = [];
    foreach ($places as $p) {
        $existingShort[strtolower($p['short_name'] ?? $p['display_name'])] = true;
        $existingShort[strtolower($p['display_name'])] = true;
    }

    foreach (ridesync_college_suggestions() as $college) {
        $key = strtolower(trim($college));
        if (isset($existingShort[$key])) {
            continue;
        }
        $places[] = [
            'display_name' => $college . ', Karnataka, India',
            'short_name' => $college,
            'aliases' => '',
            'lat' => null,
            'lon' => null,
            'source' => 'campus_directory',
        ];
    }

    $matches = [];
    foreach ($places as $place) {
        $score = ridesync_location_score($place['display_name'], $query, $place['aliases'] ?? '');
        if ($score <= 0) {
            continue;
        }
        $place['_score'] = $score;
        $place['_has_coords'] = ($place['lat'] !== null && $place['lon'] !== null) ? 1 : 0;
        $matches[] = $place;
    }

    usort($matches, function ($left, $right) {
        if ($left['_has_coords'] !== $right['_has_coords']) {
            return $right['_has_coords'] <=> $left['_has_coords'];
        }
        if ($left['_score'] === $right['_score']) {
            return strcasecmp($left['short_name'] ?? $left['display_name'], $right['short_name'] ?? $right['display_name']);
        }
        return $right['_score'] <=> $left['_score'];
    });

    return array_map(function ($place) {
        return [
            'display_name' => $place['display_name'],
            'short_name' => $place['short_name'] ?? $place['display_name'],
            'subtitle' => $place['display_name'],
            'lat' => $place['lat'],
            'lon' => $place['lon'],
            'source' => $place['source'],
            '_score' => $place['_score'],
        ];
    }, array_slice($matches, 0, max(1, (int) $limit)));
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

function ridesync_location_provider_suggestions($query, $limit = 6) {
    $query = ridesync_location_normalize_query($query);
    if (strlen($query) < 3) {
        return [];
    }

    $normalized = preg_match('/\b(india|karnataka|mangaluru|mangalore|dakshina kannada|udupi|bengaluru|bangalore)\b/i', $query)
        ? $query
        : $query . ' Karnataka India';

    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ridesync_loc_' . md5(strtolower($normalized) . '|' . (int) $limit) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 86400)) {
        $cached = @json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $baseUrl = rtrim((string) ridesync_env('RIDESYNC_LOCATION_PROVIDER_URL', 'https://nominatim.openstreetmap.org/search'), '?');
    $url = $baseUrl . '?format=jsonv2&addressdetails=1&limit=' . (int) $limit . '&countrycodes=in&q=' . rawurlencode($normalized);
    $body = ridesync_location_fetch_url($url);
    if (!is_string($body) || $body === '') {
        return [];
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return [];
    }

    $results = [];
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
            'source' => 'provider',
        ];
    }

    @file_put_contents($cacheFile, json_encode($results));
    return $results;
}

function ridesync_location_suggestions($query, $limit = 8) {
    $limit = max(1, min(12, (int) $limit));
    $query = ridesync_location_normalize_query($query);
    if (strlen($query) < 2) {
        return [];
    }

    $local = ridesync_location_local_suggestions($query, $limit);
    $localWithCoords = array_filter($local, fn($item) => $item['lat'] !== null && $item['lon'] !== null);
    $topLocalScore = !empty($localWithCoords) ? max(array_map(fn($item) => (int) ($item['_score'] ?? 0), $localWithCoords)) : 0;

    // Skip slow external geocoder call when local coordinate-backed matches are already strong.
    $shouldQueryProvider = strlen($query) >= 3 && !(count($localWithCoords) >= 3 && $topLocalScore >= 850);
    $provider = $shouldQueryProvider ? ridesync_location_provider_suggestions($query, $limit) : [];

    $merged = [];
    $seenNames = [];
    $seenCoords = [];

    foreach (array_merge($local, $provider) as $suggestion) {
        unset($suggestion['_score']);
        $nameKey = strtolower(trim((string) ($suggestion['short_name'] ?? $suggestion['display_name'])));
        if ($nameKey === '' || isset($seenNames[$nameKey])) {
            continue;
        }

        $coordKey = null;
        if ($suggestion['lat'] !== null && $suggestion['lon'] !== null && is_numeric($suggestion['lat']) && is_numeric($suggestion['lon'])) {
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
