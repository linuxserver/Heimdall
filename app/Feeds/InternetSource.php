<?php

namespace App\Feeds;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * heimdall-gusgato: internet health from the UniFi gateway's local API.
 *
 * Reads the site health summary (the "wan" and "www" parts): WAN up or down,
 * latency, the last speed test and drops. It never starts a speed test.
 * Outages are what this dashboard saw itself, checking once a minute.
 *
 * Auth: a view-only API key (UNIFI_API_KEY). Some gateway versions only take
 * the key on their newer API, so a view-only local account
 * (UNIFI_USERNAME / UNIFI_PASSWORD) can be added as a fallback.
 */
class InternetSource extends Source
{
    private const SESSION_CACHE = 'gusgato.unifi.session';

    private const OUTAGE_WINDOW = 86400;

    public function interval(): int
    {
        return 60;
    }

    public function configured(): bool
    {
        return filled($this->config('internet.url'))
            && (filled($this->config('internet.api_key')) || $this->hasAccount());
    }

    public function fetch(?array $previous): array
    {
        $health = $this->health();
        $wan = $this->subsystem($health, 'wan');
        $www = $this->subsystem($health, 'www');
        if ($wan === null && $www === null) {
            throw new FeedError('The gateway sent no internet health. Check UNIFI_SITE.');
        }

        $up = ($wan['status'] ?? null) === 'ok' && in_array($www['status'] ?? 'ok', ['ok', 'unknown'], true);
        $status = $up ? 'up' : 'down';

        $uptimeStats = $wan['uptime_stats']['WAN'] ?? null;
        $lastRun = $this->int($www['speedtest_lastrun'] ?? null);

        return [
            'status' => $status,
            'isp' => is_string($wan['isp_name'] ?? null) ? mb_substr($wan['isp_name'], 0, 60) : null,
            'latency_ms' => $this->int($www['latency'] ?? $uptimeStats['latency_average'] ?? null),
            'availability' => is_numeric($uptimeStats['availability'] ?? null) ? round((float) $uptimeStats['availability'], 2) : null,
            'up_seconds' => $this->int($www['uptime'] ?? null),
            'drops' => $this->int($www['drops'] ?? null),
            'speedtest' => $lastRun ? [
                'down_mbps' => $this->number($www['xput_down'] ?? null),
                'up_mbps' => $this->number($www['xput_up'] ?? null),
                'ping_ms' => $this->int($www['speedtest_ping'] ?? null),
                'at' => date(DATE_ATOM, $lastRun),
            ] : null,
            'outages' => $this->outages($previous, $status),
        ];
    }

    /**
     * Keep a 24-hour list of outages this dashboard saw. An outage starts on
     * the first "down" check and ends on the next "up" one.
     */
    private function outages(?array $previous, string $status): array
    {
        $now = now()->getTimestamp();
        $outages = array_values(array_filter(
            is_array($previous['outages'] ?? null) ? $previous['outages'] : [],
            fn ($o) => is_array($o) && isset($o['start'])
                && (($o['end'] ?? null) === null || strtotime($o['end']) > $now - self::OUTAGE_WINDOW)
        ));
        $open = $outages !== [] && end($outages)['end'] === null;

        if ($status === 'down' && ! $open) {
            $outages[] = ['start' => date(DATE_ATOM, $now), 'end' => null];
        } elseif ($status === 'up' && $open) {
            $outages[count($outages) - 1]['end'] = date(DATE_ATOM, $now);
        }

        return array_slice($outages, -20);
    }

    private function health(): array
    {
        $path = '/proxy/network/api/s/'.rawurlencode((string) $this->config('internet.site', 'default')).'/stat/health';

        if (filled($this->config('internet.api_key'))) {
            $response = $this->get($path, ['X-API-KEY' => (string) $this->config('internet.api_key')]);
            if ($response->successful()) {
                return $this->data($response);
            }
            if (! in_array($response->status(), [401, 403], true)) {
                throw new FeedError('The gateway answered '.$response->status().'.');
            }
            if (! $this->hasAccount()) {
                throw new FeedError('The gateway refused the API key for health stats. Add a view-only local account as UNIFI_USERNAME and UNIFI_PASSWORD.');
            }
        }

        $cookie = $this->session();
        $response = $this->get($path, ['Cookie' => $cookie]);
        if (in_array($response->status(), [401, 403], true)) {
            Cache::forget(self::SESSION_CACHE);
            $response = $this->get($path, ['Cookie' => $this->session()]);
        }
        if (! $response->successful()) {
            throw new FeedError('The gateway answered '.$response->status().'.');
        }

        return $this->data($response);
    }

    /** Log in with the local account, reusing the session for up to an hour. */
    private function session(): string
    {
        $cached = Cache::get(self::SESSION_CACHE);
        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget(self::SESSION_CACHE);
            }
        }

        try {
            $response = $this->client()->post($this->url('/api/auth/login'), [
                'username' => (string) $this->config('internet.username'),
                'password' => (string) $this->config('internet.password'),
                'rememberMe' => false,
            ]);
        } catch (ConnectionException) {
            throw new FeedError('Could not reach the gateway.');
        }
        if (! $response->successful()) {
            throw new FeedError('The gateway refused the UniFi login ('.$response->status().').');
        }

        $token = null;
        foreach ($response->toPsrResponse()->getHeader('Set-Cookie') as $header) {
            if (preg_match('/(?:^|;\s*)TOKEN=([^;]+)/', (string) $header, $m)) {
                $token = $m[1];
            }
        }
        if (! $token) {
            throw new FeedError('The gateway login did not return a session.');
        }
        $cookie = 'TOKEN='.$token;
        Cache::put(self::SESSION_CACHE, Crypt::encryptString($cookie), 3600);

        return $cookie;
    }

    private function get(string $path, array $headers): Response
    {
        try {
            return $this->client()->withHeaders($headers)->get($this->url($path));
        } catch (ConnectionException) {
            throw new FeedError('Could not reach the gateway.');
        }
    }

    private function client(): PendingRequest
    {
        return Http::timeout(8)->acceptJson()
            ->withOptions(['verify' => (bool) $this->config('internet.verify_tls', false)]);
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->config('internet.url'), '/').$path;
    }

    private function data(Response $response): array
    {
        $data = $response->json('data');
        if (! is_array($data)) {
            throw new FeedError('The gateway sent something unexpected.');
        }

        return $data;
    }

    private function subsystem(array $health, string $name): ?array
    {
        foreach ($health as $part) {
            if (is_array($part) && ($part['subsystem'] ?? null) === $name) {
                return $part;
            }
        }

        return null;
    }

    private function hasAccount(): bool
    {
        return filled($this->config('internet.username')) && filled($this->config('internet.password'));
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 1) : null;
    }
}
