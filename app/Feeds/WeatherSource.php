<?php

namespace App\Feeds;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * heimdall-gusgato: weather from Open-Meteo (free, no key). The location is
 * WEATHER_LAT / WEATHER_LON in the stack env, never in the repo.
 */
class WeatherSource extends Source
{
    /** WMO weather interpretation codes, as Open-Meteo documents them. */
    public const CONDITIONS = [
        0 => 'Clear', 1 => 'Mostly clear', 2 => 'Partly cloudy', 3 => 'Overcast',
        45 => 'Fog', 48 => 'Freezing fog',
        51 => 'Light drizzle', 53 => 'Drizzle', 55 => 'Heavy drizzle',
        56 => 'Freezing drizzle', 57 => 'Freezing drizzle',
        61 => 'Light rain', 63 => 'Rain', 65 => 'Heavy rain',
        66 => 'Freezing rain', 67 => 'Freezing rain',
        71 => 'Light snow', 73 => 'Snow', 75 => 'Heavy snow', 77 => 'Snow grains',
        80 => 'Showers', 81 => 'Showers', 82 => 'Heavy showers',
        85 => 'Snow showers', 86 => 'Heavy snow showers',
        95 => 'Thunderstorm', 96 => 'Thunderstorm, hail', 99 => 'Thunderstorm, hail',
    ];

    public function interval(): int
    {
        return 600;
    }

    public function configured(): bool
    {
        return $this->coordinate('lat', 90) !== null && $this->coordinate('lon', 180) !== null;
    }

    public function fetch(?array $previous): array
    {
        try {
            $response = Http::timeout(10)->acceptJson()->get($this->config('weather.url'), [
                'latitude' => $this->coordinate('lat', 90),
                'longitude' => $this->coordinate('lon', 180),
                'current' => 'temperature_2m,apparent_temperature,relative_humidity_2m,weather_code,wind_speed_10m,is_day',
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,sunrise,sunset',
                'temperature_unit' => 'fahrenheit',
                'wind_speed_unit' => 'mph',
                'timezone' => $this->timezone(),
                'forecast_days' => 5,
            ]);
        } catch (ConnectionException) {
            throw new FeedError('Could not reach the weather service.');
        }
        if (! $response->successful()) {
            throw new FeedError('The weather service answered '.$response->status().'.');
        }

        $current = $response->json('current');
        $daily = $response->json('daily');
        if (! is_array($current) || ! is_array($daily) || empty($daily['time'])) {
            throw new FeedError('The weather service sent something unexpected.');
        }

        $days = [];
        foreach ($daily['time'] as $i => $date) {
            $code = (int) ($daily['weather_code'][$i] ?? -1);
            $days[] = [
                'date' => (string) $date,
                'code' => $code,
                'label' => self::CONDITIONS[$code] ?? 'Unknown',
                'hi' => $this->round($daily['temperature_2m_max'][$i] ?? null),
                'lo' => $this->round($daily['temperature_2m_min'][$i] ?? null),
                'rain' => $this->round($daily['precipitation_probability_max'][$i] ?? null),
            ];
        }
        $code = (int) ($current['weather_code'] ?? -1);

        return [
            'now' => [
                'temp' => $this->round($current['temperature_2m'] ?? null),
                'feels' => $this->round($current['apparent_temperature'] ?? null),
                'humidity' => $this->round($current['relative_humidity_2m'] ?? null),
                'wind' => $this->round($current['wind_speed_10m'] ?? null),
                'code' => $code,
                'label' => self::CONDITIONS[$code] ?? 'Unknown',
                'is_day' => (bool) ($current['is_day'] ?? true),
            ],
            'sunrise' => $this->clock($daily['sunrise'][0] ?? null),
            'sunset' => $this->clock($daily['sunset'][0] ?? null),
            'days' => $days,
            'units' => ['temp' => '°F', 'wind' => 'mph'],
        ];
    }

    private function coordinate(string $axis, int $limit): ?float
    {
        $value = $this->config('weather.'.$axis);
        if (! is_numeric($value) || abs((float) $value) > $limit) {
            return null;
        }

        return round((float) $value, 4);
    }

    private function round(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    /** "2026-12-08T07:05" (local) => "7:05 AM". */
    private function clock(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/T(\d{2}):(\d{2})/', $value, $m)) {
            return null;
        }
        $h = (int) $m[1];

        return (($h % 12) ?: 12).':'.$m[2].' '.($h < 12 ? 'AM' : 'PM');
    }
}
