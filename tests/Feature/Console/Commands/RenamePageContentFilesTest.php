<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Page;
use App\Models\Scope;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\FeatureTestCase;

/**
 * The test database may hold real pages with legacy paths. Under the fake disk
 * they have no file, so these tests assert on their own pages and files and
 * never on a total of pages.
 */
class RenamePageContentFilesTest extends FeatureTestCase
{
    private const string COMMAND = 'app:rename-page-content-files';

    public function test_renames_a_legacy_file_and_updates_its_page(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.html', '<p>Hello</p>');
        $updatedAt = $page->updated_at;
        $this->travel(1)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain('Files renamed, page updated')
            ->assertSuccessful();

        $path = "page_content/{$page->scope_id}/2025-07-10_13-14-37.txt";
        $page->refresh();
        $this->assertSame($path, $page->page_content);
        $this->assertSame('<p>Hello</p>', $page->getPageContent());
        $this->assertEquals($updatedAt, $page->updated_at);
        $this->assertSame([$path], Storage::allFiles());
    }

    public function test_updates_a_page_whose_file_is_missing_and_reports_it(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.html');

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain("Page {$page->id}: no file at page_content/{$page->scope_id}/2025-07-10_13-14-37.html")
            ->assertSuccessful();

        $this->assertSame("page_content/{$page->scope_id}/2025-07-10_13-14-37.txt", $page->refresh()->page_content);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_updates_a_page_whose_file_was_already_renamed(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.html');
        $path = "page_content/{$page->scope_id}/2025-07-10_13-14-37.txt";
        Storage::put($path, '<p>Hello</p>');

        $this->artisan(self::COMMAND)->assertSuccessful();

        $this->assertSame($path, $page->refresh()->page_content);
        $this->assertSame('<p>Hello</p>', Storage::get($path));
    }

    public function test_leaves_a_page_and_file_that_already_use_the_new_extension(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.txt', '<p>Hello</p>');

        $this->artisan(self::COMMAND)->assertSuccessful();

        $this->assertSame("page_content/{$page->scope_id}/2025-07-10_13-14-37.txt", $page->refresh()->page_content);
        $this->assertSame([$page->page_content], Storage::allFiles());
    }

    public function test_running_twice_leaves_the_first_result_in_place(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.html', '<p>Hello</p>');

        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();

        $path = "page_content/{$page->scope_id}/2025-07-10_13-14-37.txt";
        $this->assertSame($path, $page->refresh()->page_content);
        $this->assertSame([$path], Storage::allFiles());
    }

    public function test_renames_a_legacy_file_no_page_refers_to_and_reports_it(): void
    {
        Storage::fake();
        Storage::put('page_content/0/2025-07-10_13-14-37.html', '<p>Orphan</p>');

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain('No page refers to page_content/0/2025-07-10_13-14-37.html')
            ->assertSuccessful();

        $this->assertSame(['page_content/0/2025-07-10_13-14-37.txt'], Storage::allFiles());
    }

    public function test_renames_a_legacy_file_that_arrives_after_its_page_was_updated(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.txt');
        Storage::put("page_content/{$page->scope_id}/2025-07-10_13-14-37.html", '<p>Late</p>');

        $this->artisan(self::COMMAND)
            ->doesntExpectOutputToContain('No page refers to')
            ->assertSuccessful();

        $this->assertSame('<p>Late</p>', $page->getPageContent());
        $this->assertSame([$page->page_content], Storage::allFiles());
    }

    public function test_fails_without_overwriting_when_both_names_exist(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.html', '<p>Legacy</p>');
        $legacyPath = $page->page_content;
        $path = "page_content/{$page->scope_id}/2025-07-10_13-14-37.txt";
        Storage::put($path, '<p>Other</p>');

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain("Both $legacyPath and $path exist")
            ->assertFailed();

        $this->assertSame($legacyPath, $page->refresh()->page_content);
        $this->assertSame('<p>Legacy</p>', Storage::get($legacyPath));
        $this->assertSame('<p>Other</p>', Storage::get($path));
    }

    public function test_dry_run_changes_nothing(): void
    {
        Storage::fake();
        $page = $this->pageAt('2025-07-10_13-14-37.html', '<p>Hello</p>');
        $legacyPath = $page->page_content;
        Storage::put('page_content/0/2025-07-10_13-14-37.html', '<p>Orphan</p>');

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('Dry run: nothing was changed.')
            ->assertSuccessful();

        $this->assertSame($legacyPath, $page->refresh()->page_content);
        $this->assertSame(['page_content/0/2025-07-10_13-14-37.html', $legacyPath], Storage::allFiles());
    }

    /**
     * A page pointing at the given file name, with the file only when content is given.
     */
    private function pageAt(string $fileName, ?string $content = null): Page
    {
        $scope = Scope::factory()->create();
        $path = "page_content/{$scope->id}/$fileName";

        if ($content !== null) {
            Storage::put($path, $content);
        }

        return Page::create([
            'scope_id' => $scope->id,
            'url' => $scope->url,
            'page_content' => $path,
        ]);
    }
}
