<?php

namespace Tests\Feature\Models\Concerns;

use App\Models\Issue;
use App\Models\Item;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class HasImagesTest extends FeatureTestCase
{
    #[Test]
    public function images_resolve_an_upload_through_the_public_disk(): void
    {
        Storage::fake('public', ['url' => 'https://bucket.example']);
        $issue = new Issue(['image_links' => ['issues/7/zoom 200%.png']]);

        [$image] = $issue->images();

        $this->assertSame('https://bucket.example/issues/7/zoom 200%.png', $image->url);
        $this->assertSame('zoom 200%.png', $image->name);
        $this->assertSame('png', $image->extension);
        $this->assertTrue($image->isUpload);
    }

    #[Test]
    public function images_leave_an_external_link_unchanged(): void
    {
        Storage::fake('public', ['url' => 'https://bucket.example']);
        $issue = new Issue(['image_links' => ['www.example.com/screenshot.png']]);

        [$image] = $issue->images();

        $this->assertSame('www.example.com/screenshot.png', $image->url);
        $this->assertFalse($image->isUpload);
    }

    #[Test]
    public function images_are_empty_without_image_links(): void
    {
        $this->assertSame([], (new Issue)->images());
    }

    #[Test]
    public function add_image_replaces_a_file_of_the_same_name_without_listing_it_twice(): void
    {
        Storage::fake('public');
        $issue = new Issue(['image_links' => ['issues/7/screenshot.png']]);
        $issue->id = 7;
        Storage::disk('public')->put('issues/7/screenshot.png', 'old');

        $issue->addImage(UploadedFile::fake()->createWithContent('screenshot.png', 'new'));

        $this->assertSame(['issues/7/screenshot.png'], $issue->image_links);
        $this->assertSame('new', Storage::disk('public')->get('issues/7/screenshot.png'));
    }

    #[Test]
    public function item_images_are_stored_under_the_issue_directory(): void
    {
        Storage::fake('public');
        $item = new Item(['issue_id' => 7]);
        $item->id = 8;

        $item->addImage(UploadedFile::fake()->image('screenshot.png'));

        $this->assertSame(['issues/7/8/screenshot.png'], $item->image_links);
        Storage::disk('public')->assertExists('issues/7/8/screenshot.png');
    }

    #[Test]
    public function uploads_use_the_configured_uploads_disk(): void
    {
        Storage::fake('public');
        Storage::fake('previews_public', ['url' => 'https://previews.example']);
        config(['filesystems.app_disks.uploads' => 'previews_public']);
        $issue = new Issue;
        $issue->id = 7;

        $issue->addImage(UploadedFile::fake()->image('screenshot.png'));
        [$image] = $issue->images();

        Storage::disk('previews_public')->assertExists('issues/7/screenshot.png');
        Storage::disk('public')->assertMissing('issues/7/screenshot.png');
        $this->assertSame('https://previews.example/issues/7/screenshot.png', $image->url);

        $issue->removeImage('screenshot.png');

        Storage::disk('previews_public')->assertMissing('issues/7/screenshot.png');
    }

    #[Test]
    public function remove_image_keeps_the_other_files_and_links(): void
    {
        Storage::fake('public');
        $issue = new Issue(['image_links' => ['issues/7/one.png', 'issues/7/two.png', 'https://example.com/external.png']]);
        $issue->id = 7;
        Storage::disk('public')->put('issues/7/one.png', 'one');
        Storage::disk('public')->put('issues/7/two.png', 'two');

        $issue->removeImage('one.png');

        $this->assertSame(['issues/7/two.png', 'https://example.com/external.png'], $issue->image_links);
        Storage::disk('public')->assertMissing('issues/7/one.png');
        Storage::disk('public')->assertExists('issues/7/two.png');
    }
}
