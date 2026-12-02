<?php

namespace App\Livewire\Forms;

use App\Enums\AIStatus;
use App\Enums\Assessment;
use App\Enums\Impact;
use App\Enums\IssueStatus;
use App\Enums\TestingMethod;
use App\Events\IssueChanged;
use App\Exports\ProjectReportGoogle;
use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Project;
use App\Models\SiaRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Validate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;
use Symfony\Component\Uid\Ulid;

class IssueForm extends Form
{
    public ?Issue $issue;

    #[Validate('nullable')]
    public $scope_id = null;
    #[Validate('required|string|max:255')]
    public string $target = '';
    #[Validate('string')]
    public string $description = '';

    #[Validate('nullable')]
    public $guideline_id = null;
    #[Validate('nullable|integer')]
    public ?int $guideline_instance = null;
    #[Validate('nullable')]
    public ?Assessment $assessment;
    #[Validate('nullable')]
    public ?TestingMethod $testing_method;
    #[Validate('string|nullable')]
    public ?string $recommendation;
    #[Validate('string|nullable')]
    public ?string $testing;
    public ?array $image_links = [];
    public array $imagesToRemove = [];
    #[Validate(['images.*' => 'nullable|mimes:jpg,png,gif,webp,mp4,pdf,eml|max:51200'])]
    public array $images = [];
    #[Validate('boolean|nullable')]
    public ?bool $content_issue = false;
    public ?Impact $impact;

    public Collection $scopeOptions;

    public static function getGuidelineSelectArray(): array
    {
        return Guideline::query()
            ->select([
                'guidelines.id',
                'guidelines.number',
                'guidelines.name',
                'guidelines.criterion_id',
                'guidelines.category_id',
            ])
            ->with(['criterion:id,number,name,level', 'category:id,name'])
            ->get()
            ->map(function (Guideline $guideline) {
                return [
                    'value' => $guideline->id,
                    'option' => "<em>{$guideline->getCriterionInfo()} [{$guideline->category->name}]</em> {$guideline->getNumber()}. $guideline->name",
                ];
            })
            ->toArray();
    }

    public function getIssueInstanceSelectArray(): array
    {
        if (!$this->issue) {
            return [];
        }

        return collect($this->issue->getGuidelineInstanceOptions())
            ->map(fn ($instance) => [
                'value' => $instance,
                'option' => $instance,
            ])
            ->toArray();
    }

    public function setModel(Issue $issue): void
    {
        $this->issue = $issue;
        $this->scope_id = $issue->scope_id ?? '';
        $this->target = $issue->target;
        $this->description = $issue->description;
        $this->guideline_id = $issue->guideline_id;
        $this->guideline_instance = $issue->guideline_instance;
        $this->assessment = $issue->assessment;
        $this->testing_method = $issue->testing_method;
        $this->recommendation = $issue->recommendation;
        $this->testing = $issue->testing;
        $this->image_links = $issue->image_links;
        $this->images = [];
        $this->content_issue = $issue->content_issue;
        $this->impact = $issue->impact;

        $this->scopeOptions = $this->issue->project->scopes
            ->map(fn($scope) => [
                'value' => $scope->id,
                'option' => $scope->title,
            ]);
    }

    public function getModel(): Issue
    {
        return $this->issue;
    }

    public function store(Project $project, ?SiaRule $rule = null, ?array $aiData = null): Issue
    {
        $this->validate();

        $attributes = array_merge($this->except('generateGuidelines'), [
            'project_id' => $project->id,
            'sia_rule_id' => $rule?->id,
        ]);
        $attributes['scope_id'] = $attributes['scope_id'] ?: null;
        $attributes['guideline_id'] = $attributes['guideline_id'] ?: null;
        if ($aiData) {
            $attributes['chat_history_ulid'] = new Ulid($aiData['chat_history_ulid'] ?? null);
            $attributes['ai_reasoning'] = $aiData['ai_reasoning'];
            $attributes['ai_status'] = AIStatus::Accepted;
        }

        $this->issue = $project->issues()->create($attributes);

        if ($project->isInVerification()) {
            $this->issue->status = IssueStatus::NewIssue;
            $this->issue->save();
        }

        $image_links = [];
        /** @var TemporaryUploadedFile $file */
        foreach ($this->images as $file) {
            $image_links[] = $file->storeAs($this->issue->imageDirectory(), $file->getClientOriginalName());
        }
        $this->issue->image_links = $image_links;
        $this->issue->save();

        event(new IssueChanged($this->issue, 'created'));

        if ($aiData) {
            Item::create([
                'issue_id' => $this->issue->id,
                ...$aiData,
            ]);
        }

        $this->flashInvalidLinksWarning();

        return $this->issue;
    }

    public function update(): void
    {
        $this->validate();

        foreach ($this->imagesToRemove as $filename) {
            $this->issue->deleteImageFile($filename);
        }

        $attributes = $this->all();
        $attributes['scope_id'] = $attributes['scope_id'] ?: null;
        $attributes['ai_status'] = AIStatus::Modified;
        $attributes['image_links'] = $this->keptImageLinks();

        /** @var TemporaryUploadedFile $file */
        foreach ($this->images as $file) {
            $originalName = $file->getClientOriginalName();
            if ($this->isDuplicate($originalName, $file)) {
                continue;
            }
            $attributes['image_links'][] = $file->storeAs($this->issue->imageDirectory(), $originalName);
        }
        $attributes['image_links'] = array_values(array_unique($attributes['image_links']));
        $this->issue->update($attributes);

        event(new IssueChanged($this->issue, 'updated'));

        $this->flashInvalidLinksWarning();
    }

    /**
     * Warn about links that will prevent the report from exporting to Google Sheets.
     */
    private function flashInvalidLinksWarning(): void
    {
        $invalidLinks = ProjectReportGoogle::findIssueFieldsWithInvalidLinks($this->issue);

        if ($invalidLinks) {
            session()->flash('warning', [
                'heading' => 'Issue saved, but these invalid links will prevent the report from exporting to Google Sheets:',
                'details' => array_map(e(...), $invalidLinks),
            ]);
        }
    }

    public function removeExistingImage(string $filename): void
    {
        $filename = basename($filename);
        $link = $this->issue->imageDirectory().'/'.$filename;
        if (! in_array($link, $this->image_links ?? [], true)) {
            return;
        }

        $this->image_links = array_values(array_diff($this->image_links, [$link]));
        $this->imagesToRemove[] = $filename;
    }

    /**
     * URLs for previewing the images that are still attached, keyed by their link.
     *
     * @return array<string, string>
     */
    public function existingImageUrls(): array
    {
        if (! isset($this->issue)) {
            return [];
        }

        return array_intersect_key($this->issue->imageUrls(), array_flip($this->image_links ?? []));
    }

    /**
     * The saved links the user has not removed. `image_links` travels through the browser, so it can
     * only take links away from what is saved, never add to it.
     *
     * @return list<string>
     */
    private function keptImageLinks(): array
    {
        return array_values(array_intersect($this->issue->image_links ?? [], $this->image_links ?? []));
    }

    private function isDuplicate(string $originalName, TemporaryUploadedFile $file): bool
    {
        if (empty($this->image_links)) {
            return false;
        }

        $existing = $this->issue->imageDirectory().'/'.$originalName;

        return in_array($existing, $this->image_links, true)
            && Storage::exists($existing)
            && Storage::size($existing) === $file->getSize()
            && md5(Storage::get($existing)) === md5($file->get());
    }
}
