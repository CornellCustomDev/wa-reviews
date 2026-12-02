<?php

namespace Tests\Feature\Models;

use App\Models\Page;
use App\Models\Scope;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\FeatureTestCase;

class PageTest extends FeatureTestCase
{
    public function test_stores_page_content_in_a_text_file_under_the_scope(): void
    {
        Storage::fake();
        $this->travelTo('2026-03-04 05:06:07');
        $scope = Scope::factory()->create();

        $page = Page::createPageContent($scope, $scope->url, '<html><body>Hello</body></html>');

        $path = "page_content/{$scope->id}/2026-03-04_05-06-07.txt";
        $this->assertSame($path, $page->page_content);
        $this->assertSame('<html><body>Hello</body></html>', Storage::get($path));
        $this->assertSame([$path], Storage::allFiles());
    }

    public function test_reads_back_the_content_and_size_it_stored(): void
    {
        Storage::fake();
        $scope = Scope::factory()->create();

        $page = Page::createPageContent($scope, $scope->url, '<p>Hello</p>');

        $this->assertSame('<p>Hello</p>', $page->getPageContent());
        $this->assertSame(12, $page->getPageContentSize());
    }

    public function test_reads_content_still_stored_under_the_legacy_html_extension(): void
    {
        Storage::fake();
        $page = $this->legacyPage('<p>Legacy</p>');

        $this->assertSame('<p>Legacy</p>', $page->getPageContent());
        $this->assertSame(13, $page->getPageContentSize());
    }

    public function test_returns_empty_content_when_the_stored_file_is_missing(): void
    {
        Storage::fake();
        $scope = Scope::factory()->create();
        $page = Page::create([
            'scope_id' => $scope->id,
            'url' => $scope->url,
            'page_content' => "page_content/{$scope->id}/2025-07-10_13-14-37.txt",
        ]);

        $this->assertSame('', $page->getPageContent());
        $this->assertSame(0, $page->getPageContentSize());
    }

    public function test_deleting_a_page_deletes_its_stored_file(): void
    {
        Storage::fake();
        $scope = Scope::factory()->create();
        $page = Page::createPageContent($scope, $scope->url, '<p>Hello</p>');
        $path = $page->page_content;

        $page->delete();

        Storage::assertMissing($path);
        $this->assertModelMissing($page);
    }

    public function test_deleting_a_page_deletes_a_file_stored_under_the_legacy_html_extension(): void
    {
        Storage::fake();
        $page = $this->legacyPage('<p>Legacy</p>');

        $page->delete();

        Storage::assertMissing($page->page_content);
    }

    private function legacyPage(string $content): Page
    {
        $scope = Scope::factory()->create();
        $path = "page_content/{$scope->id}/2025-07-10_13-14-37.html";
        Storage::put($path, $content);

        return Page::create([
            'scope_id' => $scope->id,
            'url' => $scope->url,
            'page_content' => $path,
        ]);
    }
}
