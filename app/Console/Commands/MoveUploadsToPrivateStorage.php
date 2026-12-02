<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MoveUploadsToPrivateStorage extends Command
{
    /**
     * Directories on the public disk that hold uploaded files.
     */
    private const array DIRECTORIES = ['issues', 'checklists'];

    protected $signature = 'uploads:make-private
        {--dry-run : Report what would change without moving files or updating records}';

    protected $description = 'Move uploaded issue files from the public disk to the default disk and store their links as relative paths';

    public function handle(): int
    {
        if (config('filesystems.default') === 'public') {
            $this->error('The default disk is the public disk, so there is nowhere private to move the files.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $public = Storage::disk('public');
        $private = Storage::disk();

        [$moved, $failed] = $this->moveFiles($public, $private, $dryRun);
        $issues = $this->convertLinks('issues', $private, $dryRun);
        $items = $this->convertLinks('items', $private, $dryRun);

        $verb = $dryRun ? 'Would move' : 'Moved';
        $this->info("$verb $moved file(s); converted links on $issues issue(s) and $items item(s).");

        if ($failed > 0) {
            $this->error("$failed file(s) could not be moved and are still on the public disk. Run the command again.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Copy each file to the default disk, then remove the public copy once the private one is confirmed.
     *
     * @return array{int, int} The number of files moved and the number that failed
     */
    private function moveFiles(Filesystem $public, Filesystem $private, bool $dryRun): array
    {
        $moved = 0;
        $failed = 0;

        foreach (self::DIRECTORIES as $directory) {
            foreach ($public->allFiles($directory) as $path) {
                if ($dryRun) {
                    $moved++;

                    continue;
                }

                $copied = $private->exists($path) && $private->size($path) === $public->size($path);
                if (! $copied) {
                    $stream = $public->readStream($path);
                    $copied = $stream !== null && $private->writeStream($path, $stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                if (! $copied || ! $private->exists($path)) {
                    $this->warn("Could not move $path");
                    $failed++;

                    continue;
                }

                $public->delete($path);
                $moved++;
            }

            if (! $dryRun && empty($public->allFiles($directory))) {
                $public->deleteDirectory($directory);
            }
        }

        return [$moved, $failed];
    }

    /**
     * Replace stored public URLs of a record's own uploaded files with their relative paths.
     *
     * @return int The number of records changed
     */
    private function convertLinks(string $table, Filesystem $private, bool $dryRun): int
    {
        $changed = 0;

        DB::table($table)
            ->whereNotNull('image_links')
            ->where('image_links', 'like', '%storage%')
            ->orderBy('id')
            ->each(function (object $record) use ($table, $private, $dryRun, &$changed) {
                $links = json_decode($record->image_links, true);
                if (! is_array($links)) {
                    return;
                }

                $directory = $table === 'issues'
                    ? "issues/$record->id"
                    : "issues/$record->issue_id/$record->id";

                $converted = array_values(array_map(
                    fn ($link) => is_string($link) ? $this->convertLink($link, $directory, $private) : $link,
                    $links,
                ));

                if ($converted === $links) {
                    return;
                }

                $changed++;
                if (! $dryRun) {
                    DB::table($table)->where('id', $record->id)->update(['image_links' => json_encode($converted)]);
                }
            });

        return $changed;
    }

    /**
     * Turn a public URL into a relative path when it points into the record's own upload directory,
     * whatever host it was saved under. Other links, external ones included, are left alone.
     */
    private function convertLink(string $link, string $directory, Filesystem $private): string
    {
        $urlPath = parse_url($link, PHP_URL_PATH);
        if (! preg_match('#^https?://#i', $link) || ! is_string($urlPath)) {
            return $link;
        }

        $prefix = "/storage/$directory/";
        $position = strpos($urlPath, $prefix);
        $filename = $position === false ? '' : substr($urlPath, $position + strlen($prefix));
        if ($filename === '' || str_contains($filename, '/')) {
            return $link;
        }

        // Stored URLs were not encoded, but accept an encoded one when that is the file that exists.
        $decoded = rawurldecode($filename);
        if ($decoded !== $filename && ! $private->exists("$directory/$filename") && $private->exists("$directory/$decoded")) {
            $filename = $decoded;
        }

        return "$directory/$filename";
    }
}
