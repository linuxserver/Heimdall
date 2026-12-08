<?php

return [
    // Which dashboard "/" renders: "glass" (heimdall-gusgato) or "classic" (upstream).
    // The classic one stays reachable at /classic either way.
    'dash' => env('GUSGATO_DASH', 'glass'),

    // Accent used until per-user accents land (Phase 4).
    'accent' => '#7DD3FC',
];
