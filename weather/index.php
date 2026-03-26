<?php
/**
 * Weather App - Main Page
 * 
 * A simple weather lookup app that demonstrates AppContext usage.
 * Uses Open-Meteo APIs (no API key required).
 */

require_once __DIR__ . '/../../includes/AppContext.php';

$app = new AppContext('weather');
$user = $app->requireAuth();
$layout = $app->getLayout();

// Handle weather lookup
$city = trim($_GET['city'] ?? '');
$weather = null;
$error = null;

if ($city !== '') {
    $lookup = lookupWeather($city);
    if ($lookup['success']) {
        $weather = $lookup['weather'];

        // Save to history
        $app->audit('weather_lookup', $city, $weather['description']);
        saveToHistory($app, $city, $weather);
    } else {
        $error = $lookup['error'];
    }
}

function saveToHistory($app, $city, $weather) {
    $historyFile = 'history.json';
    $history = [];
    
    $content = $app->readFile($historyFile);
    if ($content) {
        $history = json_decode($content, true) ?: [];
    }
    
    // Add to beginning, keep last 20
    array_unshift($history, [
        'city' => $city,
        'weather' => $weather,
        'timestamp' => date('c')
    ]);
    $history = array_slice($history, 0, 20);
    
    $app->writeFile($historyFile, json_encode($history, JSON_PRETTY_PRINT));
}

function lookupWeather($city) {
    $locationResponse = fetchJson('https://geocoding-api.open-meteo.com/v1/search?' . http_build_query([
        'name' => $city,
        'count' => 1,
        'language' => 'en',
        'format' => 'json',
    ]));

    if (!$locationResponse['success']) {
        return [
            'success' => false,
            'error' => 'Weather service is temporarily unavailable.',
        ];
    }

    $location = $locationResponse['data']['results'][0] ?? null;
    if (!$location) {
        return [
            'success' => false,
            'error' => 'City not found. Try a more specific search.',
        ];
    }

    $forecastResponse = fetchJson('https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude' => $location['latitude'],
        'longitude' => $location['longitude'],
        'current' => implode(',', [
            'temperature_2m',
            'relative_humidity_2m',
            'apparent_temperature',
            'weather_code',
            'wind_speed_10m',
            'wind_direction_10m',
            'pressure_msl',
            'visibility',
            'is_day',
        ]),
        'daily' => 'uv_index_max',
        'forecast_days' => 1,
        'timezone' => 'auto',
    ]));

    if (!$forecastResponse['success']) {
        return [
            'success' => false,
            'error' => 'Weather data is temporarily unavailable.',
        ];
    }

    $current = $forecastResponse['data']['current'] ?? null;
    if (!is_array($current) || !isset($current['temperature_2m'], $current['weather_code'])) {
        return [
            'success' => false,
            'error' => 'Weather data is unavailable for that location right now.',
        ];
    }

    $daily = $forecastResponse['data']['daily'] ?? [];
    $isDay = !empty($current['is_day']);
    $weatherCode = (int) $current['weather_code'];
    $temperatureC = (float) $current['temperature_2m'];
    $feelsLikeC = isset($current['apparent_temperature'])
        ? (float) $current['apparent_temperature']
        : $temperatureC;

    return [
        'success' => true,
        'weather' => [
            'city' => $location['name'] ?? $city,
            'country' => $location['country'] ?? '',
            'temp_c' => formatWeatherNumber($temperatureC),
            'temp_f' => formatWeatherNumber(($temperatureC * 9 / 5) + 32),
            'feels_like_c' => formatWeatherNumber($feelsLikeC),
            'humidity' => formatWeatherNumber($current['relative_humidity_2m'] ?? null),
            'wind_kmph' => formatWeatherNumber($current['wind_speed_10m'] ?? null),
            'wind_dir' => degreesToCompass($current['wind_direction_10m'] ?? null),
            'description' => describeWeatherCode($weatherCode, $isDay),
            'icon' => (string) $weatherCode,
            'is_day' => $isDay,
            'uv' => isset($daily['uv_index_max'][0]) ? formatWeatherNumber($daily['uv_index_max'][0], 1) : '--',
            'visibility' => isset($current['visibility'])
                ? formatWeatherNumber(((float) $current['visibility']) / 1000, 1)
                : '--',
            'pressure' => formatWeatherNumber($current['pressure_msl'] ?? null),
        ],
    ];
}

function fetchJson($url) {
    $response = false;
    $statusCode = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Doki Weather App/1.0.1',
        ]);

        $response = curl_exec($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $context = stream_context_create([
            'http' => [
                'timeout' => 10,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\n",
                'user_agent' => 'Doki Weather App/1.0.1',
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
            $statusCode = (int) $matches[1];
        }
    }

    if ($response === false || $statusCode >= 400) {
        return [
            'success' => false,
            'status' => $statusCode,
        ];
    }

    if (strncmp($response, "\xEF\xBB\xBF", 3) === 0) {
        $response = substr($response, 3);
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return [
            'success' => false,
            'status' => $statusCode,
        ];
    }

    return [
        'success' => true,
        'status' => $statusCode,
        'data' => $data,
    ];
}

function formatWeatherNumber($value, $precision = 0) {
    if ($value === null || $value === '') {
        return '--';
    }

    $number = (float) $value;
    if ($precision === 0) {
        return (string) round($number);
    }

    $formatted = number_format($number, $precision, '.', '');
    return rtrim(rtrim($formatted, '0'), '.');
}

function degreesToCompass($degrees) {
    if ($degrees === null || $degrees === '') {
        return '--';
    }

    $directions = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
    $normalized = fmod((float) $degrees + 360, 360);
    $index = (int) round($normalized / 22.5) % 16;

    return $directions[$index];
}

function describeWeatherCode($code, $isDay) {
    switch ((int) $code) {
        case 0:
            return $isDay ? 'Clear sky' : 'Clear';
        case 1:
            return 'Mainly clear';
        case 2:
            return 'Partly cloudy';
        case 3:
            return 'Overcast';
        case 45:
        case 48:
            return 'Fog';
        case 51:
        case 53:
        case 55:
            return 'Drizzle';
        case 56:
        case 57:
            return 'Freezing drizzle';
        case 61:
        case 63:
        case 65:
            return 'Rain';
        case 66:
        case 67:
            return 'Freezing rain';
        case 71:
        case 73:
        case 75:
        case 77:
            return 'Snow';
        case 80:
        case 81:
        case 82:
            return 'Rain showers';
        case 85:
        case 86:
            return 'Snow showers';
        case 95:
            return 'Thunderstorm';
        case 96:
        case 99:
            return 'Thunderstorm with hail';
        default:
            return 'Current conditions';
    }
}

function getWeatherIcon($code, $isDay = true) {
    switch ((int) $code) {
        case 0:
            return $isDay ? 'fa-sun' : 'fa-moon';
        case 1:
        case 2:
            return $isDay ? 'fa-cloud-sun' : 'fa-cloud-moon';
        case 3:
            return 'fa-cloud';
        case 45:
        case 48:
            return 'fa-smog';
        case 51:
        case 53:
        case 55:
        case 56:
        case 57:
        case 61:
        case 63:
        case 65:
        case 66:
        case 67:
        case 80:
        case 81:
        case 82:
            return 'fa-cloud-rain';
        case 71:
        case 73:
        case 75:
        case 77:
        case 85:
        case 86:
            return 'fa-snowflake';
        case 95:
        case 96:
        case 99:
            return 'fa-bolt';
        default:
            return 'fa-cloud';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php $layout->renderHead('Weather - Lookup'); ?>
    <style>
        .weather-search {
            max-width: 600px;
            margin: 0 auto 40px;
        }

        .search-form {
            display: flex;
            gap: 12px;
        }

        .search-input {
            flex: 1;
            padding: 16px 20px;
            font-size: 18px;
            background: var(--bg-secondary);
            border: 2px solid var(--border-color);
            border-radius: 12px;
            color: var(--text-primary);
            transition: all 0.2s;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--accent-primary);
        }

        .search-btn {
            padding: 16px 32px;
            font-size: 16px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            border: none;
            border-radius: 12px;
            color: white;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .search-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(14, 165, 233, 0.4);
        }

        .weather-card {
            max-width: 600px;
            margin: 0 auto;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            border-radius: 24px;
            padding: 40px;
            color: white;
            box-shadow: 0 20px 40px rgba(14, 165, 233, 0.3);
        }

        .weather-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
        }

        .weather-location h2 {
            font-size: 28px;
            margin: 0 0 4px 0;
        }

        .weather-location p {
            opacity: 0.8;
            margin: 0;
        }

        .weather-date {
            text-align: right;
            opacity: 0.8;
            font-size: 14px;
        }

        .weather-main {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 30px;
            margin-bottom: 30px;
        }

        .weather-icon {
            font-size: 80px;
            opacity: 0.9;
        }

        .weather-temp {
            text-align: center;
        }

        .temp-value {
            font-size: 72px;
            font-weight: 300;
            line-height: 1;
        }

        .temp-unit {
            font-size: 24px;
            opacity: 0.8;
        }

        .weather-desc {
            font-size: 18px;
            opacity: 0.9;
            margin-top: 8px;
        }

        .weather-details {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            padding-top: 30px;
            border-top: 1px solid rgba(255,255,255,0.2);
        }

        .detail-item {
            text-align: center;
        }

        .detail-item i {
            font-size: 20px;
            opacity: 0.8;
            margin-bottom: 8px;
            display: block;
        }

        .detail-value {
            font-size: 18px;
            font-weight: 600;
        }

        .detail-label {
            font-size: 12px;
            opacity: 0.7;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .error-message {
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            border-radius: 12px;
            color: #ef4444;
            text-align: center;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            margin: 0 0 8px 0;
            color: var(--text-secondary);
        }

        .quick-cities {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .quick-city {
            padding: 8px 16px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border-color);
            border-radius: 20px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 13px;
            transition: all 0.2s;
        }

        .quick-city:hover {
            background: var(--accent-primary);
            color: white;
            border-color: var(--accent-primary);
        }

        .sandboxed-notice {
            max-width: 600px;
            margin: 40px auto 0;
            padding: 16px 20px;
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 12px;
            color: #f59e0b;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sandboxed-notice i {
            font-size: 20px;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <?php $layout->renderSidebar(); ?>

        <main class="main-content">
            <div class="content-area">
                <?php $app->renderAppHeader(); ?>

                <!-- Search Form -->
                <div class="weather-search">
                    <form method="GET" class="search-form">
                        <input type="text" 
                               name="city" 
                               class="search-input" 
                               placeholder="Enter city name..." 
                               value="<?= htmlspecialchars($city) ?>"
                               autofocus>
                        <button type="submit" class="search-btn">
                            <i class="fas fa-search"></i>
                            Search
                        </button>
                    </form>
                </div>

                <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
                <?php elseif ($weather): ?>
                <!-- Weather Card -->
                <div class="weather-card">
                    <div class="weather-header">
                        <div class="weather-location">
                            <h2><?= htmlspecialchars($weather['city']) ?></h2>
                            <p><?= htmlspecialchars($weather['country']) ?></p>
                        </div>
                        <div class="weather-date">
                            <?= date('l') ?><br>
                            <?= date('F j, Y') ?>
                        </div>
                    </div>

                    <div class="weather-main">
                        <div class="weather-icon">
                            <i class="fas <?= getWeatherIcon($weather['icon'], $weather['is_day'] ?? true) ?>"></i>
                        </div>
                        <div class="weather-temp">
                            <div class="temp-value">
                                <?= htmlspecialchars($weather['temp_c']) ?>
                                <span class="temp-unit">°C</span>
                            </div>
                            <div class="weather-desc">
                                <?= htmlspecialchars($weather['description']) ?>
                            </div>
                        </div>
                    </div>

                    <div class="weather-details">
                        <div class="detail-item">
                            <i class="fas fa-temperature-half"></i>
                            <div class="detail-value"><?= htmlspecialchars($weather['feels_like_c']) ?>°</div>
                            <div class="detail-label">Feels Like</div>
                        </div>
                        <div class="detail-item">
                            <i class="fas fa-droplet"></i>
                            <div class="detail-value"><?= htmlspecialchars($weather['humidity']) ?>%</div>
                            <div class="detail-label">Humidity</div>
                        </div>
                        <div class="detail-item">
                            <i class="fas fa-wind"></i>
                            <div class="detail-value"><?= htmlspecialchars($weather['wind_kmph']) ?></div>
                            <div class="detail-label">Wind km/h</div>
                        </div>
                        <div class="detail-item">
                            <i class="fas fa-sun"></i>
                            <div class="detail-value"><?= htmlspecialchars($weather['uv']) ?></div>
                            <div class="detail-label">UV Index</div>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <!-- Empty State -->
                <div class="empty-state">
                    <i class="fas fa-cloud-sun"></i>
                    <h3>Search for a city</h3>
                    <p>Enter a city name to see the current weather</p>
                    
                    <div class="quick-cities">
                        <a href="?city=Paris" class="quick-city">Paris</a>
                        <a href="?city=London" class="quick-city">London</a>
                        <a href="?city=New+York" class="quick-city">New York</a>
                        <a href="?city=Tokyo" class="quick-city">Tokyo</a>
                        <a href="?city=Sydney" class="quick-city">Sydney</a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Sandboxed Notice -->
                <div class="sandboxed-notice">
                    <i class="fas fa-lock"></i>
                    <div>
                        <strong>Sandboxed App</strong> - This app keeps its search history in app storage
                        and fetches live conditions from a public weather API.
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
