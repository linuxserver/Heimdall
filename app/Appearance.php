<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * heimdall-gusgato: one user's Glass look.
 *
 * @property int $user_id
 * @property string|null $phone_image
 * @property int $focus_x
 * @property int $focus_y
 * @property int $dim
 * @property int $blur
 * @property string|null $accent
 */
class Appearance extends Model
{
    public const DEFAULT_ACCENT = '#7DD3FC';

    public const PRESETS = ['#7DD3FC', '#86EFAC', '#C4B5FD', '#FCD34D', '#F9A8D4', '#FDBA74'];

    protected $fillable = ['user_id', 'phone_image', 'focus_x', 'focus_y', 'dim', 'blur', 'accent'];

    protected $attributes = [
        'focus_x' => 50,
        'focus_y' => 50,
        'dim' => 25,
        'blur' => 18,
    ];

    protected $casts = [
        'focus_x' => 'integer',
        'focus_y' => 'integer',
        'dim' => 'integer',
        'blur' => 'integer',
    ];

    /**
     * The user's saved look, or the defaults (unsaved) if they have none yet
     * or the table isn't there yet.
     */
    public static function forUser(?User $user): self
    {
        if ($user && Schema::hasTable('appearances')) {
            $saved = self::where('user_id', $user->getId())->first();
            if ($saved) {
                return $saved;
            }
        }

        return new self(['user_id' => $user?->getId()]);
    }

    public function accentColour(): string
    {
        return $this->accent ?: self::DEFAULT_ACCENT;
    }

    /**
     * Text colour for things drawn on the accent: dark on light accents, white on dark ones.
     */
    public function accentInk(): string
    {
        return self::relativeLuminance($this->accentColour()) > 0.4 ? '#0B0F14' : '#FFFFFF';
    }

    public static function relativeLuminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [0, 2, 4]);
        $linear = array_map(
            fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            $channels
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
