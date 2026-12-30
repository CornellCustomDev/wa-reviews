<?php

namespace Tests\Feature\Migrations;

use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class ConvertImageLinksToRelativePathsTest extends FeatureTestCase
{
    public static function imageLinks(): array
    {
        return [
            'old production site' => [
                'https://wa-reviews.hosting.cornell.edu/storage/issues/7/zoom 200%.png',
                'issues/7/zoom 200%.png',
            ],
            'old dev site' => [
                'https://dev-wa-reviews.hosting.cornell.edu/storage/issues/7/8/screenshot.png',
                'issues/7/8/screenshot.png',
            ],
            'local development' => [
                'https://wa-reviews.test/storage/issues/7/screenshot.png',
                'issues/7/screenshot.png',
            ],
            'Laravel Cloud bucket' => [
                'https://fls-a359d67a-949f-45ac-9779-275d32fdafa7.laravel.cloud/issues/7/screenshot.png',
                'issues/7/screenshot.png',
            ],
            'external link' => [
                'https://drive.google.com/file/d/abc/view',
                'https://drive.google.com/file/d/abc/view',
            ],
            'external link with issues path' => [
                'https://example.com/issues/7/screenshot.png',
                'https://example.com/issues/7/screenshot.png',
            ],
        ];
    }

    #[Test]
    #[DataProvider('imageLinks')]
    public function up_converts_upload_urls_to_relative_paths(string $link, string $expected): void
    {
        $issue = Issue::factory()->create(['image_links' => [$link]]);
        $item = Item::factory()->create(['issue_id' => $issue->id, 'guideline_id' => $this->createGuidelineId(), 'image_links' => [$link]]);

        $this->migration()->up();

        $this->assertSame([$expected], $issue->fresh()->image_links);
        $this->assertSame([$expected], $item->fresh()->image_links);
    }

    #[Test]
    public function down_restores_public_disk_urls(): void
    {
        Storage::fake('public', ['url' => 'https://wa-reviews.test/storage']);
        $issue = Issue::factory()->create(['image_links' => ['issues/7/screenshot.png', 'https://drive.google.com/file/d/abc/view']]);

        $this->migration()->down();

        $this->assertSame(
            ['https://wa-reviews.test/storage/issues/7/screenshot.png', 'https://drive.google.com/file/d/abc/view'],
            $issue->fresh()->image_links
        );
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_04_112654_convert_image_links_to_relative_paths.php');
    }

    private function createGuidelineId(): int
    {
        $id = Guideline::max('id') + 1;
        Guideline::factory()->create(['id' => $id]);

        return $id;
    }
}
