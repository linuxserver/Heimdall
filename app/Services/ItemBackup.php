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

    /** Largest single icon read out of an uploaded zip. */
    public const MAX_ICON_BYTES = 5 * 1024 * 1024;

    /** Most icons read out of one uploaded zip. */
    public const MAX_ICONS = 2000;

    /**
     * Largest HeimdallExport.json read out of an uploaded zip, and most entries
     * in it. A typical app takes under 1 KB. Decoded JSON can take far more
     * memory than its size, so these keep even a hostile file within PHP's
     * default 128 MB.
     */
    public const MAX_JSON_BYTES = 1024 * 1024;

    public const MAX_ITEMS = 5000;

    /** Most icon data read out of one uploaded zip, all icons together. */
    public const MAX_TOTAL_ICON_BYTES = 100 * 1024 * 1024;

    /**
     * The exported item rows. The stored config, which can hold passwords and
     * API keys, is only there for items the visitor may change.
     */
    public static function rows(): Collection
    {
        return self::items()->map(fn (Item $item) => self::row($item));
    }

    private static function items(): Collection
    {
        return Item::with('parents')
            ->where('deleted_at', null)
            ->where('type', '0')
            ->orderBy('order', 'asc')
            ->get();
    }

    private static function row(Item $item): array
    {
        return [
            'title' => $item->title,
            'colour' => $item->colour,
            'url' => $item->url,
            'description' => $item->isChangeable() ? $item->description : null,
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
    }

    /**
     * Write a zip with the item JSON and every stored icon the items use.
     * Each row also names its icon's path inside the zip, or null when the
     * item has no stored icon.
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

        $zipPaths = [];
        $rows = self::items()->map(function (Item $item) use (&$zipPaths) {
            $stored = self::storedIcon($item->icon);
            if ($stored !== null) {
                $zipPaths[$stored] ??= self::zipIconPath($stored, $zipPaths);
            }

            return self::row($item) + ['icon' => $stored === null ? null : $zipPaths[$stored]];
        });

        $zip->addFromString(self::JSON_NAME, json_encode($rows->values(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        foreach ($zipPaths as $stored => $inZip) {
            $zip->addFile(Storage::disk('public')->path($stored), $inZip);
        }

        // The icon files are only read here, so this is where a bad one shows up
        if (! $zip->close()) {
            throw new RuntimeException('Could not write the export zip.');
        }

        return $path;
    }

    /**
     * Read an uploaded backup zip. Icons are read straight from the archive,
     * never extracted to disk by name: each must be an image of an allowed
     * type, SVGs are sanitized, and when $store is true they are saved under
     * a name made from their contents. Items whose icon is missing or not
     * valid come back without one. A zip over the size limits is refused
     * before anything is saved.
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
            $items = self::readItems($zip);

            $stored = [];
            foreach (self::iconsToRead($zip, $items) as $name => $size) {
                $stored[$name] = self::importIcon($zip, $name, $size, $store);
            }
        } finally {
            $zip->close();
        }

        foreach ($items as $index => $item) {
            $icon = $item['icon'] ?? null;
            $items[$index]['icon'] = is_string($icon) ? ($stored[$icon] ?? null) : null;
        }

        return [
            'items' => $items,
            'icons' => count(array_filter($stored)),
        ];
    }

    /**
     * The apps listed in the zip's JSON. Entries that are not apps are skipped.
     *
     * @return array<int, array>
     */
    private static function readItems(ZipArchive $zip): array
    {
        $stat = $zip->statName(self::JSON_NAME);
        if ($stat !== false && $stat['size'] > self::MAX_JSON_BYTES) {
            throw new RuntimeException(__('app.backup.error_too_large'));
        }

        $json = $stat === false ? false : $zip->getFromName(self::JSON_NAME, self::MAX_JSON_BYTES);
        $entries = $json === false ? null : json_decode($json, true);
        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new RuntimeException(__('app.backup.error_no_data'));
        }
        if (count($entries) > self::MAX_ITEMS) {
            throw new RuntimeException(__('app.backup.error_too_large'));
        }

        $items = array_values(array_filter($entries, 'is_array'));
        if ($items === [] && $entries !== []) {
            throw new RuntimeException(__('app.backup.error_no_data'));
        }

        return $items;
    }

    /**
     * The icons the items use, as zip path => size, each listed once. Sizes are
     * checked here, before any icon is read: one that is too large on its own
     * is left out, and too much icon data in total refuses the whole zip.
     *
     * @return array<string, int>
     */
    private static function iconsToRead(ZipArchive $zip, array $items): array
    {
        $names = collect($items)
            ->pluck('icon')
            ->filter(fn ($icon) => is_string($icon) && self::safeZipIconPath($icon))
            ->unique()
            ->take(self::MAX_ICONS);

        $total = 0;
        $icons = [];
        foreach ($names as $name) {
            $stat = $zip->statName($name);
            if ($stat === false || $stat['size'] > self::MAX_ICON_BYTES) {
                continue;
            }

            $total += $stat['size'];
            if ($total > self::MAX_TOTAL_ICON_BYTES) {
                throw new RuntimeException(__('app.backup.error_too_large'));
            }
            $icons[$name] = $stat['size'];
        }

        return $icons;
    }

    /**
     * Never reads past $size, the size the zip gives for the icon: a zip that
     * understates it gets a cut-off icon, not a way around the limits.
     *
     * @return string|null the stored path (or, when not storing, the path it
     *                     would get), or null when the entry is not a valid icon
     */
    private static function importIcon(ZipArchive $zip, string $name, int $size, bool $store): ?string
    {
        $contents = $size > 0 ? $zip->getFromName($name, $size) : false;
        if ($contents === false) {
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
            if (Storage::disk('public')->fileExists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Where a stored icon goes in the zip: icons/ plus its own file name, kept
     * to the characters safeZipIconPath() accepts, and numbered when a
     * different icon already has that name.
     *
     * @param  array<string, string>  $taken  stored path => path in the zip
     */
    private static function zipIconPath(string $stored, array $taken): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($stored));
        $path = 'icons/'.$name;
        for ($i = 2; in_array($path, $taken, true); $i++) {
            $path = "icons/$i-$name";
        }

        return $path;
    }

    /**
     * Only plain icons/<file> entries are read; isImage() checks the type.
     */
    private static function safeZipIconPath(string $name): bool
    {
        return preg_match('#^icons/[A-Za-z0-9._-]+$#D', $name) === 1
            && ! str_contains($name, '..');
    }
}
