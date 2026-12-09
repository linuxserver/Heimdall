<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * heimdall-gusgato: the cached result of one live widget source.
 *
 * @property string $key
 * @property bool $ok
 * @property array|null $data
 * @property string|null $error
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $attempted_at
 */
class Feed extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'ok', 'data', 'error', 'fetched_at', 'attempted_at'];

    protected $casts = [
        'ok' => 'boolean',
        'data' => 'array',
        'fetched_at' => 'datetime',
        'attempted_at' => 'datetime',
    ];

    /**
     * What the dashboard may see of every source: never a URL, key or raw
     * upstream error, only the cleaned-up data and a short message.
     */
    public static function snapshot(): array
    {
        $rows = Schema::hasTable('feeds') ? self::all()->keyBy('key') : collect();
        $out = [];
        foreach (Feeds\Feeds::sources() as $key => $source) {
            $row = $rows->get($key);
            $out[$key] = [
                'configured' => $source->configured(),
                'ok' => (bool) $row?->ok,
                'error' => $row?->error,
                'fetched_at' => $row?->fetched_at?->toIso8601String(),
                'stale_after' => $source->interval() * 3,
                'data' => $row?->data,
            ];
        }

        return $out;
    }
}
