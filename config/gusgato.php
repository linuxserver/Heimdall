<?php

return [
    // Which dashboard "/" renders: "glass" (heimdall-gusgato) or "classic" (upstream).
    // The classic one stays reachable at /classic either way.
    'dash' => env('GUSGATO_DASH', 'glass'),

    // Accent used until per-user accents land (Phase 4).
    'accent' => '#7DD3FC',

    /*
    | Live widget sources (Phase 7). Every value comes from the container's
    | environment (the Portainer stack env UI), never from the repo: this repo
    | is public, and the UniFi key and the calendar address are credentials.
    | A source with nothing set is simply "not set up" on the dashboard.
    */
    'feeds' => [
        // Time zone the widgets show times in (the LSIO image sets TZ).
        'timezone' => env('TZ', 'America/New_York'),

        'weather' => [
            'lat' => env('WEATHER_LAT'),
            'lon' => env('WEATHER_LON'),
            'url' => env('WEATHER_API_URL', 'https://api.open-meteo.com/v1/forecast'),
        ],

        'internet' => [
            // The UniFi gateway's local address.
            'url' => env('UNIFI_URL', 'https://192.168.1.1'),
            'site' => env('UNIFI_SITE', 'default'),
            // A view-only local API key (UniFi Network > Settings > Control Plane > Integrations).
            'api_key' => env('UNIFI_API_KEY'),
            // Fallback when the gateway refuses the key on its stats API:
            // a local, view-only admin account made for this dashboard.
            'username' => env('UNIFI_USERNAME'),
            'password' => env('UNIFI_PASSWORD'),
            // Gateways ship a self-signed certificate.
            'verify_tls' => (bool) env('UNIFI_VERIFY_TLS', false),
        ],

        'calendar' => [
            // Google Calendar > Settings > the calendar > "Secret address in iCal format".
            'ics_url' => env('CALENDAR_ICS_URL'),
            'days' => (int) env('CALENDAR_DAYS', 7),
        ],
    ],
];
