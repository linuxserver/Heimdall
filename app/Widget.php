<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * heimdall-gusgato: a widget on a user's Glass dashboard.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property int $x
 * @property int $y
 * @property int $w
 * @property int $h
 * @property array|null $config
 */
class Widget extends Model
{
    public const COLUMNS = 12;

    public const MAX_WIDGETS = 50;

    /**
     * The widget types this build knows, with their default and minimum size
     * in grid cells. Apps widgets grow to fit their tiles, so their h is only
     * a starting point.
     */
    public const TYPES = [
        'clock' => ['w' => 4, 'h' => 3, 'minW' => 2, 'minH' => 2],
        'apps' => ['w' => 12, 'h' => 4, 'minW' => 3, 'minH' => 2],
        // Live widgets (Phase 7): drawn by glass.js from GET /widgets/data.
        'weather' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 3],
        'internet' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 3],
        'calendar' => ['w' => 4, 'h' => 6, 'minW' => 3, 'minH' => 3],
    ];

    /** Widget types whose content comes from a live source (see App\Feeds\Feeds). */
    public const LIVE = ['weather', 'internet', 'calendar'];

    protected $fillable = ['user_id', 'type', 'x', 'y', 'w', 'h', 'config'];

    protected $casts = [
        'config' => 'array',
        'x' => 'integer',
        'y' => 'integer',
        'w' => 'integer',
        'h' => 'integer',
    ];

    /**
     * The saved layout for a user, or the default layout when they have none
     * (or the table is not there yet, e.g. the first request after an upgrade).
     * Defaults are not saved until the user saves a layout.
     */
    public static function forUser(?User $user): Collection
    {
        $saved = collect();
        if ($user && Schema::hasTable('widgets')) {
            $saved = self::where('user_id', $user->getId())
                ->orderBy('y')->orderBy('x')->get();
        }

        return $saved->isNotEmpty() ? $saved : self::defaults();
    }

    public static function defaults(): Collection
    {
        return collect([
            new self(['type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3, 'config' => []]),
            new self(['type' => 'apps', 'x' => 0, 'y' => 3, 'w' => 12, 'h' => 4, 'config' => ['tag' => 'all']]),
        ]);
    }

    public function minW(): int
    {
        return self::TYPES[$this->type]['minW'] ?? 1;
    }

    public function minH(): int
    {
        return self::TYPES[$this->type]['minH'] ?? 1;
    }

    public function isLive(): bool
    {
        return in_array($this->type, self::LIVE, true);
    }

    public function tag(): string
    {
        return (string) ($this->config['tag'] ?? 'all');
    }
}
