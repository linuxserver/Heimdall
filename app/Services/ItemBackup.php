<?php

namespace App\Services;

use App\Item;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Exports and imports the item list, either as plain JSON (data only) or as
 * a zip holding that JSON plus the icon files the items use.
 */
class ItemBackup
{
    public const JSON_NAME = 'HeimdallExport.json';

    public const ICON_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'bmp'];

    /** Largest single icon read out of an uploaded zip. */
    public const MAX_ICON_BYTES = 5 * 1024 * 1024;

    /** Most icons read out of one uploaded zip. */
    public const MAX_ICONS = 2000;

    /**
     * The exported item rows. With icons, each row also names the icon's path
     * inside the zip (or null when the item has no stored icon).
     */
    public static function rows(bool $withIcons = false): Collection
    {
        return Item::with('parents')
            ->where('deleted_at', null)
            ->where('type', '0')
            ->orderBy('order', 'asc')
            ->get()
            ->map(function (Item $item) use ($withIcons) {
                $row = [
                    'title' => $item->title,
                    'colour' => $item->colour,
                    'url' => $item->url,
                    'description' => $item->description,
                    'appid' => $item->appid,
                    'appdescription' => $item->appdescription,
                    'pinned' => $item->pinned,
                    'pinned_order' => $item->order,
                    'tags' => $item->parents
                        ->where('id', '!=', 0)
                        ->pluck('title')
                        ->values()
                        ->all(),
                ];

                if ($withIcons) {
                    $row['icon'] = self::storedIcon($item->icon) ? self::zipIconPath($item->icon) : null;
                }

                return $row;
            });
    }

    /**
     * Write a zip with the item JSON and every stored icon the items use.
     *
     * @return string the path of the temporary zip file
     */
    public static function createZip(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'heimdall-export-');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export zip.');
        }

        $rows = self::rows(true);
        $zip->addFromString(self::JSON_NAME, json_encode($rows->values(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $added = [];
        Item::where('type', '0')->whereNotNull('icon')->pluck('icon')->unique()
            ->each(function ($icon) use ($zip, &$added) {
                $stored = self::storedIcon($icon);
                $inZip = self::zipIconPath($icon);
                if ($stored && ! isset($added[$inZip])) {
                    $zip->addFromString($inZip, Storage::disk('public')->get($stored));
                    $added[$inZip] = true;
                }
            });

        $zip->close();

        return $path;
    }

    /**
     * Read an uploaded backup zip. Icons are read straight from the archive,
     * never extracted to disk by name: each must be an image of an allowed
     * type, SVGs are sanitized, and when $store is true they are saved under
     * a name made from their contents. Items whose icon is missing or not
     * valid come back without one.
     *
     * @return array{items: array<int, array>, icons: int}
     */
    public static function readZip(UploadedFile $file, bool $store): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath(), ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__('app.backup.error_not_zip'));
        }

        try {
            $json = $zip->getFromName(self::JSON_NAME);
            $items = $json === false ? null : json_decode($json, true);
            if (! is_array($items) || ! array_is_list($items)) {
                throw new RuntimeException(__('app.backup.error_no_data'));
            }

            $stored = [];
            foreach ($items as $index => $item) {
                $icon = is_array($item) ? ($item['icon'] ?? null) : null;
                $items[$index]['icon'] = null;

                if (! is_string($icon) || ! self::safeZipIconPath($icon)) {
                    continue;
                }

                if (! array_key_exists($icon, $stored)) {
                    $stored[$icon] = count($stored) < self::MAX_ICONS
                        ? self::importIcon($zip, $icon, $store)
                        : null;
                }
                $items[$index]['icon'] = $stored[$icon];
            }
        } finally {
            $zip->close();
        }

        return [
            'items' => $items,
            'icons' => count(array_filter($stored)),
        ];
    }

    /**
     * @return string|null the stored path (or, when not storing, the path it
     *                     would get), or null when the entry is not a valid icon
     */
    private static function importIcon(ZipArchive $zip, string $name, bool $store): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false || $stat['size'] > self::MAX_ICON_BYTES) {
            return null;
        }

        $contents = $zip->getFromName($name);
        if ($contents === false || strlen($contents) > self::MAX_ICON_BYTES) {
            return null;
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($extension === 'svg') {
            $contents = (new Sanitizer)->sanitize($contents);
            if ($contents === false || stripos($contents, '<script') !== false) {
                return null;
            }
        }

        if (! isImage($contents, $extension)) {
            return null;
        }

        $path = 'icons/'.md5($contents).'.'.$extension;
        if ($store && ! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, $contents);
        }

        return $path;
    }

    /**
     * The icon's path on the public disk, when it is a file stored there.
     */
    private static function storedIcon(?string $icon): ?string
    {
        if (! $icon || str_contains($icon, '://') || str_contains($icon, '..')) {
            return null;
        }

        // Older items point at supportedapps/, which is served from icons/
        foreach ([$icon, str_replace('supportedapps', 'icons', $icon)] as $candidate) {
            if (Storage::disk('public')->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function zipIconPath(string $icon): string
    {
        return 'icons/'.basename($icon);
    }

    /**
     * Only plain icons/<file>.<image extension> entries are read.
     */
    private static function safeZipIconPath(string $name): bool
    {
        return (bool) preg_match('#^icons/[A-Za-z0-9._-]+$#', $name)
            && ! str_contains($name, '..')
            && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::ICON_EXTENSIONS, true);
    }
}
