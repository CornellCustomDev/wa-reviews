<?php

namespace Tests\Feature;

use App\Enums\Roles;
use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

class IssueFileControllerTest extends FeatureTestCase
{
    private function makeIssueForTeamOf(User $user, array $imageLinks = ['shot.png']): Issue
    {
        $project = Project::factory()->create(['team_id' => $user->teams()->first()->id]);
        $issue = Issue::factory()->create(['project_id' => $project->id]);
        $issue->update(['image_links' => array_map(fn ($name) => "issues/$issue->id/$name", $imageLinks)]);

        return $issue;
    }

    private function makeItem(Issue $issue): Item
    {
        $guidelineId = Guideline::max('id') + 1;
        Guideline::factory()->create(['id' => $guidelineId]);

        return Item::factory()->create(['issue_id' => $issue->id, 'guideline_id' => $guidelineId]);
    }

    #[Test]
    public function team_member_is_redirected_to_a_temporary_url_that_expires_in_ten_minutes(): void
    {
        Storage::fake();
        $this->freezeTime();
        $issue = $this->makeIssueForTeamOf($this->getLoggedInTestUser([Roles::Reviewer]));
        Storage::put("issues/$issue->id/shot.png", 'image');

        $response = $this->get(route('issue.file', [$issue, 'shot.png']));

        $response->assertRedirect(Storage::temporaryUrl("issues/$issue->id/shot.png", now()->addMinutes(10)));
    }

    #[Test]
    public function user_outside_the_team_is_forbidden_and_gets_no_temporary_url(): void
    {
        Storage::fake();
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $this->getLoggedInTestUser([Roles::Reviewer]);

        $response = $this->get(route('issue.file', [$issue, 'shot.png']));

        $response->assertForbidden();
        $this->assertNull($issue->temporaryImageUrl('shot.png'));
    }

    #[Test]
    public function file_that_is_not_attached_to_the_issue_is_not_found(): void
    {
        Storage::fake();
        $issue = $this->makeIssueForTeamOf($this->getLoggedInTestUser([Roles::Reviewer]));
        Storage::put("issues/$issue->id/other.png", 'image');

        $this->get(route('issue.file', [$issue, 'other.png']))->assertNotFound();
    }

    #[Test]
    public function link_into_another_issues_directory_is_never_served(): void
    {
        Storage::fake();
        $user = $this->getLoggedInTestUser([Roles::Reviewer]);
        $otherIssue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $issue = $this->makeIssueForTeamOf($user);
        $issue->update(['image_links' => ["issues/$otherIssue->id/shot.png"]]);

        $this->get(route('issue.file', [$issue, 'shot.png']))->assertNotFound();
        $this->assertSame([], $issue->imageUrls());
    }

    #[Test]
    public function team_member_is_redirected_to_a_temporary_url_for_an_item_file(): void
    {
        Storage::fake();
        $this->freezeTime();
        $issue = $this->makeIssueForTeamOf($this->getLoggedInTestUser([Roles::Reviewer]));
        $item = $this->makeItem($issue);
        $item->update(['image_links' => ["issues/$issue->id/$item->id/shot.png"]]);

        $response = $this->get(route('issue.item.file', [$issue, $item, 'shot.png']));

        $response->assertRedirect(Storage::temporaryUrl("issues/$issue->id/$item->id/shot.png", now()->addMinutes(10)));
    }

    #[Test]
    public function item_file_requested_through_another_issue_is_not_found(): void
    {
        Storage::fake();
        $user = $this->getLoggedInTestUser([Roles::Reviewer]);
        $issue = $this->makeIssueForTeamOf($user);
        $otherIssue = $this->makeIssueForTeamOf($user);
        $item = $this->makeItem($otherIssue);
        $item->update(['image_links' => ["issues/$otherIssue->id/$item->id/shot.png"]]);

        $this->get(route('issue.item.file', [$issue, $item, 'shot.png']))->assertNotFound();
    }

    #[Test]
    public function external_links_are_used_as_they_are(): void
    {
        $issue = $this->makeIssueForTeamOf($this->getLoggedInTestUser([Roles::Reviewer]));
        $issue->update(['image_links' => ['https://example.com/shot.png']]);

        $this->assertSame(['https://example.com/shot.png' => 'https://example.com/shot.png'], $issue->imageUrls());
    }

    #[Test]
    public function shared_link_redirects_a_visitor_without_an_account_to_a_temporary_url(): void
    {
        Storage::fake();
        $this->freezeTime();
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $link = $issue->sharedImageUrl("issues/$issue->id/shot.png");

        $response = $this->get($link);

        $response->assertRedirect(Storage::temporaryUrl("issues/$issue->id/shot.png", now()->addMinutes(10)));
    }

    #[Test]
    public function shared_link_still_works_after_the_site_moves_to_another_host(): void
    {
        Storage::fake();
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $link = $issue->sharedImageUrl("issues/$issue->id/shot.png");

        $response = $this->get('https://new-host.example.edu'.parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY));

        $response->assertRedirect();
    }

    #[Test]
    public function shared_link_without_a_valid_signature_is_forbidden(): void
    {
        Storage::fake();
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $otherIssue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $signature = parse_url($issue->sharedImageUrl("issues/$issue->id/shot.png"), PHP_URL_QUERY);

        $this->get(route('shared.issue.file', [$issue, 'shot.png']))->assertForbidden();
        $this->get(route('shared.issue.file', [$otherIssue, 'shot.png']).'?'.$signature)->assertForbidden();
    }

    #[Test]
    public function shared_link_to_a_file_removed_from_the_issue_is_not_found(): void
    {
        Storage::fake();
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $link = $issue->sharedImageUrl("issues/$issue->id/shot.png");
        $issue->update(['image_links' => []]);

        $this->get($link)->assertNotFound();
    }

    #[Test]
    public function shared_link_to_an_item_file_redirects_a_visitor_without_an_account(): void
    {
        Storage::fake();
        $this->freezeTime();
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $item = $this->makeItem($issue);
        $item->update(['image_links' => ["issues/$issue->id/$item->id/shot.png"]]);

        $response = $this->get($item->sharedImageUrl("issues/$issue->id/$item->id/shot.png"));

        $response->assertRedirect(Storage::temporaryUrl("issues/$issue->id/$item->id/shot.png", now()->addMinutes(10)));
    }

    #[Test]
    public function external_links_are_shared_as_they_are(): void
    {
        $issue = $this->makeIssueForTeamOf($this->makeTestUser([Roles::Reviewer]));
        $issue->update(['image_links' => ['https://example.com/shot.png']]);

        $this->assertSame(['https://example.com/shot.png' => 'https://example.com/shot.png'], $issue->sharedImageUrls());
    }
}
