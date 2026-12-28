<?php

namespace App\Helpers;

use CompileError;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Installs an app from the zip the app source has for it.
 *
 * The zip may only hold the app's own folder, app/SupportedApps/<name>. All of
 * it is checked and read before the first file is written, so a zip that is
 * refused changes nothing.
 */
class AppArchive
{
    // The largest app has 6 entries and unpacks to 20 KB.
    private const MAX_ENTRIES = 200;

    private const MAX_BYTES = 10 * 1024 * 1024;

    /**
     * @param string $contents the zip itself
     * @param string $name the app's class name, which is also its folder
     * @throws RuntimeException when the zip is refused or cannot be written
     */
    public static function install(string $contents, string $name): void
    {
        $path = tempnam(sys_get_temp_dir(), 'heimdall-app');
        try {
            File::put($path, $contents);
            $files = self::read($path, $name);
        } finally {
            File::delete($path);
        }

        self::write($files, $name);
    }

    /**
     * @return array<string, string> path below app/SupportedApps => contents
     */
    private static function read(string $path, string $name): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('it is not a zip');
        }

        try {
            $files = [];
            foreach (self::checkedEntries($zip, $name) as $index => $entry) {
                // Never reads past the size that was checked. A zip that
                // understates it has a checksum for more than was read.
                $contents = $entry['size'] > 0 ? $zip->getFromIndex($index) : '';
                if ($contents === false || crc32($contents) !== $entry['crc']) {
                    throw new RuntimeException('it is damaged');
                }
                $files[$entry['name']] = $contents;
            }
        } finally {
            $zip->close();
        }

        if (! isset($files["$name/$name.php"])) {
            throw new RuntimeException('it does not hold the class of the app');
        }

        // The class may also need a newer PHP than this one
        try {
            token_get_all($files["$name/$name.php"], TOKEN_PARSE);
        } catch (CompileError $e) {
            throw new RuntimeException('its class cannot be read: '.$e->getMessage(), 0, $e);
        }

        return $files;
    }

    /**
     * The files in the zip by their index, once every entry has been checked.
     *
     * @return array<int, array> as given by ZipArchive::statIndex()
     */
    private static function checkedEntries(ZipArchive $zip, string $name): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('it has too many entries');
        }

        $entries = [];
        $names = [];
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            if ($entry === false) {
                throw new RuntimeException('it is damaged');
            }
            if (! self::isInFolder($entry['name'], $name) || ! self::isFileOrFolder($zip, $index)) {
                throw new RuntimeException('it holds something other than the files of the app');
            }

            $total += $entry['size'];
            if ($entry['size'] < 0 || $total > self::MAX_BYTES) {
                throw new RuntimeException('it is too large');
            }

            // On some disks "a" and "A" are the same file.
            $lowercase = mb_strtolower($entry['name']);
            if (isset($names[$lowercase])) {
                throw new RuntimeException('it holds two files with the same name');
            }
            $names[$lowercase] = true;

            if (! str_ends_with($entry['name'], '/')) {
                $entries[$index] = $entry;
            }
        }

        return $entries;
    }

    /**
     * Whether an entry is $folder itself or a plain path below it.
     */
    private static function isInFolder(string $entry, string $folder): bool
    {
        if (! str_starts_with($entry, $folder.'/') || preg_match('/[\\\\\x00-\x1f]/', $entry)) {
            return false;
        }

        $segments = explode('/', str_ends_with($entry, '/') ? substr($entry, 0, -1) : $entry);

        return array_intersect($segments, ['', '.', '..']) === [];
    }

    /**
     * Whether an entry is not a link or a device. The type is in the Unix mode,
     * which is zero in a zip made without one, as the app source's are.
     */
    private static function isFileOrFolder(ZipArchive $zip, int $index): bool
    {
        $zip->getExternalAttributesIndex($index, $system, $attributes);

        return in_array(($attributes >> 16) & 0170000, [0, 0040000, 0100000], true);
    }

    /**
     * Puts the files in place, or changes nothing. They are first written to a
     * folder beside the app's, so a full disk stops this before the app is
     * touched. An update that fails is tried again the next time, as the app
     * keeps its old sha until then.
     *
     * @param array<string, string> $files
     */
    private static function write(array $files, string $name): void
    {
        $apps = app_path('SupportedApps');
        $work = $apps.'/.'.$name.'-'.bin2hex(random_bytes(4));

        try {
            self::deleteLeftovers($apps, $name);

            foreach ($files as $file => $contents) {
                self::ensureFolderOf("$work/new/$file");
                File::put("$work/new/$file", $contents);
            }

            if (is_dir("$apps/$name")) {
                self::replaceFiles(array_keys($files), $apps, $work);
            } else {
                File::move("$work/new/$name", "$apps/$name");
            }
        } catch (Throwable $e) {
            throw new RuntimeException('it could not be written: '.$e->getMessage(), 0, $e);
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Moves the new files over an installed version, and that version back if
     * one of them cannot be moved. Files the zip does not have, such as the
     * icon of an app that was added by hand, stay in place.
     *
     * @param string[] $files
     */
    private static function replaceFiles(array $files, string $apps, string $work): void
    {
        foreach ($files as $file) {
            if (is_file("$apps/$file")) {
                self::ensureFolderOf("$work/old/$file");
                File::copy("$apps/$file", "$work/old/$file");
            }
        }

        $started = [];
        try {
            foreach ($files as $file) {
                // Noted first: a move to another disk can stop half way
                $started[] = $file;
                self::ensureFolderOf("$apps/$file");
                File::move("$work/new/$file", "$apps/$file");
            }
        } catch (Throwable $e) {
            foreach ($started as $file) {
                self::putBack($file, $apps, $work);
            }

            throw $e;
        }
    }

    /**
     * Undoes the move of one file. If that fails, the others are still undone.
     */
    private static function putBack(string $file, string $apps, string $work): void
    {
        try {
            if (is_file("$work/old/$file")) {
                File::move("$work/old/$file", "$apps/$file");

                return;
            }

            File::delete("$apps/$file");
            // The folders made for it are empty again
            $folder = dirname($file);
            while (str_contains($folder, '/') && @rmdir("$apps/$folder")) {
                $folder = dirname($folder);
            }
        } catch (Throwable $e) {
            Log::error('The earlier version of '.$file.' could not be put back: '.$e->getMessage());
        }
    }

    /**
     * Deletes the work folders of installs that were stopped before they could
     * do so. An install that is still running has a newer one.
     */
    private static function deleteLeftovers(string $apps, string $name): void
    {
        foreach (File::glob("$apps/.$name-*", GLOB_ONLYDIR) as $folder) {
            // Gone by now if it is that of another install, which just ended
            $time = @filemtime($folder);
            if ($time !== false && $time < time() - 3600) {
                File::deleteDirectory($folder);
            }
        }
    }

    private static function ensureFolderOf(string $path): void
    {
        File::ensureDirectoryExists(dirname($path));
    }
}
