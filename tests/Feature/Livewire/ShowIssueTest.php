<?php

namespace Tests\Feature\Livewire;

use App\Enums\ProjectStatus;
use App\Enums\Roles;
use App\Livewire\Issues\ShowIssue;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class ShowIssueTest extends FeatureTestCase
{
    #[Test]
    public function renders_preview_for_upload_and_link_for_external_image(): void
    {
        Storage::fake('public', ['url' => 'https://bucket.example']);
        $user = $this->getLoggedInTestUser([Roles::Reviewer]);
        $project = Project::factory()->create(['team_id' => $user->teams()->first()->id, 'status' => ProjectStatus::InProgress]);
        $project->assignToUser($user);
        $issue = Issue::factory()->create([
            'project_id' => $project->id,
            'image_links' => ['issues/7/screenshot.png', 'https://drive.google.com/file/d/abc/view'],
        ]);

        $component = Livewire::test(ShowIssue::class, ['issue' => $issue]);

        $component->assertSeeHtml('src="https://bucket.example/issues/7/screenshot.png"');
        $component->assertSeeHtml('<a href="https://drive.google.com/file/d/abc/view" target="_blank">');
    }
}
