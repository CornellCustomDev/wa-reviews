<?php

namespace App\Console\Commands;

use App\Models\Page;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Moves page content stored as `.html` to the extension new files are written
 * with. Safe to run repeatedly: a second run finds nothing left to do.
 */
class RenamePageContentFiles extends Command
{
    protected $signature = 'app:rename-page-content-files
        {--dry-run : Report what would change without renaming files or updating rows.}';

    protected $description = 'Rename stored page content from .html to .txt, and update the pages that point at it.';

    /**
     * Legacy paths already dealt with through their page, so the sweep of the
     * disk does not report them a second time.
     *
     * @var array<string, true>
     */
    private array $handledPaths = [];

    /** @var array{renamed: int, repointed: int, missing: int, orphaned: int, conflicts: int, failed: int} */
    private array $counts = [
        'renamed' => 0,
        'repointed' => 0,
        'missing' => 0,
        'orphaned' => 0,
        'conflicts' => 0,
        'failed' => 0,
    ];

    public function handle(): int
    {
        $this->renameFilesOfPages();
        $this->renameFilesWithoutLegacyPage();

        $this->report();

        return $this->counts['conflicts'] + $this->counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Pages still pointing at a legacy path. A page whose file is missing is
     * repointed as well: the file is unreadable either way, and a copy synced
     * later can only arrive under the new name.
     */
    private function renameFilesOfPages(): void
    {
        Page::query()
            ->where('page_content', 'like', '%'. '.html')
            ->lazyById()
            ->each(function (Page $page): void {
                $legacyPath = $page->page_content;

                if (! $this->isLegacyPath($legacyPath)) {
                    return;
                }

                $this->handledPaths[$legacyPath] = true;
                $path = $this->renamedPath($legacyPath);

                if (Storage::exists($legacyPath)) {
                    if (! $this->renameFile($legacyPath, $path)) {
                        return;
                    }

                    $this->counts['renamed']++;
                } elseif (Storage::exists($path)) {
                    $this->counts['repointed']++;
                } else {
                    $this->counts['missing']++;
                    $this->components->warn("Page {$page->id}: no file at $legacyPath; path updated anyway.");
                }

                if (! $this->option('dry-run')) {
                    // Through the query builder: a rename is not a change to the page.
                    Page::query()->whereKey($page->id)->toBase()->update(['page_content' => $path]);
                }
            });
    }

    /**
     * Legacy files no page points at by their legacy path: either the page was
     * repointed before the file arrived, or no page refers to the file at all.
     * Both are renamed, so neither is lost when the directory goes to a bucket.
     */
    private function renameFilesWithoutLegacyPage(): void
    {
        foreach (Storage::allFiles(Page::STORAGE_PATH) as $legacyPath) {
            if (! $this->isLegacyPath($legacyPath) || isset($this->handledPaths[$legacyPath])) {
                continue;
            }

            $path = $this->renamedPath($legacyPath);

            if (! $this->renameFile($legacyPath, $path)) {
                continue;
            }

            if (Page::query()->where('page_content', $path)->exists()) {
                $this->counts['renamed']++;
            } else {
                $this->counts['orphaned']++;
                $this->components->warn("No page refers to $legacyPath; renamed anyway.");
            }
        }
    }

    /**
     * Never overwrites: two files claiming one name need a person to look.
     */
    private function renameFile(string $legacyPath, string $path): bool
    {
        if (Storage::exists($path)) {
            $this->counts['conflicts']++;
            $this->components->error("Both $legacyPath and $path exist; left untouched.");

            return false;
        }

        if ($this->option('dry-run')) {
            return true;
        }

        try {
            $moved = Storage::move($legacyPath, $path);
        } catch (Throwable $exception) {
            $moved = false;
            report($exception);
        }

        if (! $moved) {
            $this->counts['failed']++;
            $this->components->error("Could not rename $legacyPath.");
        }

        return $moved;
    }

    private function isLegacyPath(string $path): bool
    {
        return str_ends_with($path, '.html');
    }

    private function renamedPath(string $legacyPath): string
    {
        return Str::beforeLast($legacyPath, '.html').Page::STORAGE_EXTENSION;
    }

    private function report(): void
    {
        if ($this->option('dry-run')) {
            $this->components->info('Dry run: nothing was changed.');
        }

        $this->components->twoColumnDetail('Files renamed, page updated', (string) $this->counts['renamed']);
        $this->components->twoColumnDetail('Pages updated, file already renamed', (string) $this->counts['repointed']);
        $this->components->twoColumnDetail('Pages updated, file missing', (string) $this->counts['missing']);
        $this->components->twoColumnDetail('Files renamed, no page refers to them', (string) $this->counts['orphaned']);
        $this->components->twoColumnDetail('Skipped, both names exist', (string) $this->counts['conflicts']);
        $this->components->twoColumnDetail('Failed to rename', (string) $this->counts['failed']);
    }
}
