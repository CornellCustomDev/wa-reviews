<?php

namespace Tests\Feature\Livewire;

use App\Enums\IssueStatus;
use App\Enums\ProjectStatus;
use App\Enums\Roles;
use App\Livewire\Forms\IssueForm;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Scope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class IssueFormTest extends FeatureTestCase
{
    #[Test] public function store_saves_issue(): void
    {
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create(['status' => ProjectStatus::InProgress]);
        $scope = Scope::factory()->create(['project_id' => $project->id]);

        $component = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.scope_id', $scope->id)
            ->set('form.target', 'https://example.com/page')
            ->set('form.description', 'Missing alt text on image.');

        $issue = $component->instance()->form->store($project);

        $this->assertEmpty($issue->status);
    }

    #[Test] public function store_with_invalid_link_saves_and_warns_about_export(): void
    {
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create(['status' => ProjectStatus::InProgress]);
        $scope = Scope::factory()->create(['project_id' => $project->id]);
        $recommendation = '<p><a href="mailto:a@b.edu&quot;&gt;a@b.edu&lt;/a&gt;">Someone</a></p>';

        $component = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.scope_id', $scope->id)
            ->set('form.target', 'https://example.com/page')
            ->set('form.description', 'Missing alt text on image.')
            ->set('form.recommendation', $recommendation);

        $issue = $component->instance()->form->store($project);

        $this->assertEquals($recommendation, (string) $issue->fresh()->recommendation);
        $this->assertEquals(['Recommendations: &quot;Someone&quot;'], session('warning.details'));
    }

    #[Test] public function store_without_invalid_links_does_not_warn(): void
    {
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create(['status' => ProjectStatus::InProgress]);
        $scope = Scope::factory()->create(['project_id' => $project->id]);

        $component = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.scope_id', $scope->id)
            ->set('form.target', 'https://example.com/page')
            ->set('form.description', '<p><a href="https://example.com/help">Help</a></p>');

        $component->instance()->form->store($project);

        $this->assertFalse(session()->has('warning'));
    }

    #[Test] public function store_sets_new_issue_status_when_project_is_in_verification(): void
    {
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create(['status' => ProjectStatus::VerificationReview]);
        $scope = Scope::factory()->create(['project_id' => $project->id]);

        $component = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.scope_id', $scope->id)
            ->set('form.target', 'https://example.com/page')
            ->set('form.description', 'Missing alt text on image.');

        $issue = $component->instance()->form->store($project);

        $this->assertEquals(IssueStatus::NewIssue, $issue->status);
    }

    #[Test] public function store_saves_uploaded_image_as_path_on_public_disk(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create(['status' => ProjectStatus::InProgress]);
        $scope = Scope::factory()->create(['project_id' => $project->id]);
        $component = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.scope_id', $scope->id)
            ->set('form.target', 'https://example.com/page')
            ->set('form.images', [UploadedFile::fake()->image('screenshot.png')]);

        $issue = $component->instance()->form->store($project);

        $this->assertSame(["issues/$issue->id/screenshot.png"], $issue->fresh()->image_links);
        Storage::disk('public')->assertExists("issues/$issue->id/screenshot.png");
    }

    #[Test] public function update_removes_existing_image_and_keeps_external_link(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $issue = Issue::factory()->create();
        Storage::disk('public')->put("issues/$issue->id/screenshot.png", 'image');
        $issue->update(['image_links' => ["issues/$issue->id/screenshot.png", 'https://example.com/external.png']]);
        $form = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.images', [])
            ->instance()->form;
        $form->setModel($issue);

        $form->removeExistingImage('screenshot.png');
        $form->update();

        $this->assertSame(['https://example.com/external.png'], $issue->fresh()->image_links);
        Storage::disk('public')->assertMissing("issues/$issue->id/screenshot.png");
    }

    #[Test] public function update_does_not_add_upload_identical_to_existing_image(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $issue = Issue::factory()->create();
        $upload = UploadedFile::fake()->image('screenshot.png');
        Storage::disk('public')->put("issues/$issue->id/screenshot.png", $upload->getContent());
        $issue->update(['image_links' => ["issues/$issue->id/screenshot.png"]]);
        $component = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.images', [$upload]);
        $form = $component->instance()->form;
        $images = $form->images;
        $form->setModel($issue);
        $form->images = $images;

        $form->update();

        $this->assertSame(["issues/$issue->id/screenshot.png"], $issue->fresh()->image_links);
    }

    #[Test] public function update_removes_link_to_missing_file_and_keeps_external_link(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $issue = Issue::factory()->create();
        $issue->update(['image_links' => ["issues/$issue->id/missing.png", 'https://example.com/external.png']]);
        $form = Livewire::test(ComponentWithForm::class, ['formClass' => IssueForm::class])
            ->set('form.images', [])
            ->instance()->form;
        $form->setModel($issue);

        $form->removeExistingImage('missing.png');
        $form->update();

        $this->assertSame(['https://example.com/external.png'], $issue->fresh()->image_links);
    }
}
