<?php

namespace Tests\Feature;

use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

class MoveUploadsToPrivateStorageTest extends FeatureTestCase
{
    private function makeItem(Issue $issue): Item
    {
        $guidelineId = Guideline::max('id') + 1;
        Guideline::factory()->create(['id' => $guidelineId]);

        return Item::factory()->create(['issue_id' => $issue->id, 'guideline_id' => $guidelineId]);
    }

    #[Test]
    public function files_move_from_the_public_disk_to_the_default_disk(): void
    {
        Storage::fake();
        Storage::fake('public');
        Storage::disk('public')->put('issues/1/shot.png', 'issue image');
        Storage::disk('public')->put('issues/1/2/item.png', 'item image');
        Storage::disk('public')->put('checklists/17/checklist.xlsx', 'checklist');
        Storage::disk('public')->put('logos/logo.png', 'logo');

        $this->artisan('uploads:make-private')->assertSuccessful();

        $this->assertSame('issue image', Storage::get('issues/1/shot.png'));
        $this->assertSame('item image', Storage::get('issues/1/2/item.png'));
        $this->assertSame('checklist', Storage::get('checklists/17/checklist.xlsx'));
        $this->assertSame(['logos/logo.png'], Storage::disk('public')->allFiles());
    }

    #[Test]
    public function stored_urls_of_a_records_own_files_become_relative_paths(): void
    {
        Storage::fake();
        Storage::fake('public');
        $issue = Issue::factory()->create();
        $item = $this->makeItem($issue);
        $issue->update(['image_links' => [
            "https://old-server.example.edu/storage/issues/$issue->id/shot one.png",
            'https://example.com/storage/issues/0/not-ours.png',
            'https://box.example.com/s/abc123',
        ]]);
        $item->update(['image_links' => ["http://localhost/storage/issues/$issue->id/$item->id/item.png"]]);

        $this->artisan('uploads:make-private')->assertSuccessful();

        $this->assertSame([
            "issues/$issue->id/shot one.png",
            'https://example.com/storage/issues/0/not-ours.png',
            'https://box.example.com/s/abc123',
        ], $issue->fresh()->image_links);
        $this->assertSame(["issues/$issue->id/$item->id/item.png"], $item->fresh()->image_links);
    }

    #[Test]
    public function running_again_changes_nothing(): void
    {
        Storage::fake();
        Storage::fake('public');
        $issue = Issue::factory()->create();
        $issue->update(['image_links' => ["http://localhost/storage/issues/$issue->id/shot.png"]]);
        Storage::disk('public')->put("issues/$issue->id/shot.png", 'issue image');
        $this->artisan('uploads:make-private')->assertSuccessful();

        $this->artisan('uploads:make-private')->assertSuccessful();

        $this->assertSame(["issues/$issue->id/shot.png"], $issue->fresh()->image_links);
        $this->assertSame('issue image', Storage::get("issues/$issue->id/shot.png"));
    }

    #[Test]
    public function file_already_copied_by_an_interrupted_run_is_removed_from_the_public_disk(): void
    {
        Storage::fake();
        Storage::fake('public');
        Storage::put('issues/1/shot.png', 'issue image');
        Storage::disk('public')->put('issues/1/shot.png', 'issue image');

        $this->artisan('uploads:make-private')->assertSuccessful();

        Storage::disk('public')->assertMissing('issues/1/shot.png');
        $this->assertSame('issue image', Storage::get('issues/1/shot.png'));
    }

    #[Test]
    public function dry_run_moves_and_converts_nothing(): void
    {
        Storage::fake();
        Storage::fake('public');
        $issue = Issue::factory()->create();
        $link = "http://localhost/storage/issues/$issue->id/shot.png";
        $issue->update(['image_links' => [$link]]);
        Storage::disk('public')->put("issues/$issue->id/shot.png", 'issue image');

        $this->artisan('uploads:make-private --dry-run')->assertSuccessful();

        $this->assertSame([$link], $issue->fresh()->image_links);
        Storage::disk('public')->assertExists("issues/$issue->id/shot.png");
        Storage::assertMissing("issues/$issue->id/shot.png");
    }

    #[Test]
    public function command_fails_when_the_default_disk_is_the_public_disk(): void
    {
        config(['filesystems.default' => 'public']);
        Storage::fake('public');
        Storage::disk('public')->put('issues/1/shot.png', 'issue image');

        $this->artisan('uploads:make-private')->assertFailed();

        Storage::disk('public')->assertExists('issues/1/shot.png');
    }
}
