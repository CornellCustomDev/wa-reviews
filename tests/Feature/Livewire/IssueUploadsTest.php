<?php

namespace Tests\Feature\Livewire;

use App\Enums\ProjectStatus;
use App\Enums\Roles;
use App\Livewire\Issues\CreateIssue;
use App\Livewire\Issues\ShowIssue;
use App\Livewire\Issues\UpdateIssue;
use App\Livewire\Items\UpdateItem;
use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Project;
use App\Models\Scope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class IssueUploadsTest extends FeatureTestCase
{
    private function makeScopeForReviewer(): Scope
    {
        $user = $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create([
            'team_id' => $user->teams()->first()->id,
            'status' => ProjectStatus::InProgress,
        ]);
        $project->assignToUser($user);

        return Scope::factory()->create(['project_id' => $project->id]);
    }

    private function makeIssueWithFiles(Scope $scope, array $filenames): Issue
    {
        $issue = Issue::factory()->create(['project_id' => $scope->project_id, 'scope_id' => $scope->id]);
        $links = [];
        foreach ($filenames as $filename) {
            $links[] = "issues/$issue->id/$filename";
            Storage::put("issues/$issue->id/$filename", "contents of $filename");
        }
        $issue->update(['image_links' => $links]);

        return $issue;
    }

    private function makeItem(Issue $issue): Item
    {
        $guidelineId = Guideline::max('id') + 1;
        Guideline::factory()->create(['id' => $guidelineId]);

        return Item::factory()->create(['issue_id' => $issue->id, 'guideline_id' => $guidelineId]);
    }

    #[Test]
    public function creating_an_issue_stores_the_upload_on_the_default_disk_and_saves_its_relative_path(): void
    {
        Storage::fake();
        Storage::fake('public');
        $scope = $this->makeScopeForReviewer();

        Livewire::test(CreateIssue::class, ['scope' => $scope])
            ->set('form.target', 'Main navigation')
            ->set('form.description', 'Missing alt text on image.')
            ->set('form.images', [UploadedFile::fake()->image('shot.png')])
            ->call('save')
            ->assertHasNoErrors();

        $issue = Issue::where('scope_id', $scope->id)->sole();
        $this->assertSame(["issues/$issue->id/shot.png"], $issue->image_links);
        Storage::assertExists("issues/$issue->id/shot.png");
        Storage::disk('public')->assertMissing("issues/$issue->id/shot.png");
    }

    #[Test]
    public function new_upload_is_previewed_before_it_is_saved(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();

        Livewire::test(CreateIssue::class, ['scope' => $scope])
            ->set('form.images', [UploadedFile::fake()->image('shot.png')])
            ->assertSee('Preview of image: shot.png');
    }

    #[Test]
    public function issue_page_shows_uploads_through_the_access_controlled_route(): void
    {
        Storage::fake();
        $issue = $this->makeIssueWithFiles($this->makeScopeForReviewer(), ['shot.png']);

        Livewire::test(ShowIssue::class, ['issue' => $issue])
            ->assertSeeHtml('src="'.route('issue.file', [$issue, 'shot.png']).'"');
    }

    #[Test]
    public function edit_form_previews_existing_uploads_through_the_access_controlled_route(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, ['shot.png']);

        Livewire::test(UpdateIssue::class, ['scope' => $scope, 'issue' => $issue])
            ->assertSeeHtml('src="'.route('issue.file', [$issue, 'shot.png']).'"');
    }

    #[Test]
    public function removing_an_upload_deletes_its_file_and_link_and_keeps_the_others(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, ['keep.png', 'remove.png']);

        Livewire::test(UpdateIssue::class, ['scope' => $scope, 'issue' => $issue])
            ->call('removeExistingImage', 'remove.png')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(["issues/$issue->id/keep.png"], $issue->fresh()->image_links);
        Storage::assertMissing("issues/$issue->id/remove.png");
        Storage::assertExists("issues/$issue->id/keep.png");
    }

    #[Test]
    public function removing_the_last_upload_deletes_the_issue_directory(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, ['remove.png']);

        Livewire::test(UpdateIssue::class, ['scope' => $scope, 'issue' => $issue])
            ->call('removeExistingImage', 'remove.png')
            ->call('save');

        $this->assertSame([], $issue->fresh()->image_links);
        Storage::assertDirectoryEmpty('issues');
    }

    #[Test]
    public function removing_cannot_reach_a_file_outside_the_issue_directory(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, ['shot.png']);
        $otherIssue = $this->makeIssueWithFiles($scope, ['shot.png']);

        Livewire::test(UpdateIssue::class, ['scope' => $scope, 'issue' => $issue])
            ->call('removeExistingImage', "../$otherIssue->id/shot.png")
            ->call('save');

        Storage::assertExists("issues/$otherIssue->id/shot.png");
    }

    #[Test]
    public function links_added_in_the_browser_are_not_saved(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, ['shot.png']);

        Livewire::test(UpdateIssue::class, ['scope' => $scope, 'issue' => $issue])
            ->set('form.image_links', ["issues/$issue->id/shot.png", 'page_content/1/secret.html'])
            ->call('save');

        $this->assertSame(["issues/$issue->id/shot.png"], $issue->fresh()->image_links);
    }

    #[Test]
    public function uploading_to_an_existing_issue_adds_the_file_and_keeps_external_links(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, []);
        $issue->update(['image_links' => ['https://example.com/shot.png']]);

        Livewire::test(UpdateIssue::class, ['scope' => $scope, 'issue' => $issue])
            ->set('form.images', [UploadedFile::fake()->image('new.png')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            ['https://example.com/shot.png', "issues/$issue->id/new.png"],
            $issue->fresh()->image_links,
        );
        Storage::assertExists("issues/$issue->id/new.png");
    }

    #[Test]
    public function uploading_to_an_item_stores_the_file_in_the_item_directory(): void
    {
        Storage::fake();
        $scope = $this->makeScopeForReviewer();
        $issue = $this->makeIssueWithFiles($scope, []);
        $item = $this->makeItem($issue);

        Livewire::test(UpdateItem::class, ['issue' => $issue, 'item' => $item])
            ->set('form.images', [UploadedFile::fake()->image('shot.png')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(["issues/$issue->id/$item->id/shot.png"], $item->fresh()->image_links);
        Storage::assertExists("issues/$issue->id/$item->id/shot.png");
    }
}
