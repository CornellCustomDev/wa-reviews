<?php

namespace App\Livewire\Forms;

use App\Enums\Assessment;
use App\Enums\Impact;
use App\Enums\TestingMethod;
use App\Events\ItemChanged;
use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Validate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

class ItemForm extends Form
{
    public ?Item $item;

    #[Validate('required')]
    public $guideline_id = '';
    #[Validate('required')]
    public Assessment $assessment;
    #[Validate('string|nullable|max:255')]
    public ?string $description;
    #[Validate('nullable')]
    public ?TestingMethod $testing_method;
    #[Validate('string|nullable')]
    public ?string $recommendation;
    #[Validate('string|nullable')]
    public ?string $testing = '';
    public ?array $image_links = [];
    public array $imagesToRemove = [];
    #[Validate(['images.*' => 'nullable|image'])]
    public array $images = [];
    #[Validate('boolean|nullable')]
    public ?bool $content_issue = false;
    public ?Impact $impact;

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
            ->with(['criterion:id,number,level', 'category:id,name'])
            ->get()
            ->map(function (Guideline $guideline) {
                return [
                    'value' => $guideline->id,
                    'option' => "<em>{$guideline->getCriterionInfo()} [{$guideline->category->name}]</em> {$guideline->getNumber()}. $guideline->name",
                ];
            })
            ->toArray();
    }

    public function setModel(Item $item): void
    {
        $this->item = $item;
        $this->guideline_id = $item->guideline_id;
        $this->assessment = $item->assessment;
        $this->description = $item->description;
        $this->testing_method = $item->testing_method;
        $this->recommendation = $item->recommendation;
        $this->testing = $item->testing;
        $this->image_links = $item->image_links;
        $this->images = [];
        $this->content_issue = $item->content_issue;
        $this->impact = $item->impact;
    }

    public function getModel(): Item
    {
        return $this->item;
    }

    public function store(Issue $issue): void
    {
        $this->validate();

        $item = $issue->items()->create($this->all());

        $image_links = [];
        /** @var TemporaryUploadedFile $file */
        foreach ($this->images as $file) {
            $image_links[] = $file->storeAs($item->imageDirectory(), $file->getClientOriginalName());
        }
        $item->image_links = $image_links;
        $item->save();

        event(new ItemChanged($item, 'created'));
    }

    public function removeExistingImage(string $filename): void
    {
        $filename = basename($filename);
        $link = $this->item->imageDirectory().'/'.$filename;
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
        if (! isset($this->item)) {
            return [];
        }

        return array_intersect_key($this->item->imageUrls(), array_flip($this->image_links ?? []));
    }

    /**
     * The saved links the user has not removed. `image_links` travels through the browser, so it can
     * only take links away from what is saved, never add to it.
     *
     * @return list<string>
     */
    private function keptImageLinks(): array
    {
        return array_values(array_intersect($this->item->image_links ?? [], $this->image_links ?? []));
    }

    public function update(?string $field = null): void
    {
        $this->validate();

        if ($field) {
            $this->item->update([$field => $this->$field]);
            return;
        }

        foreach ($this->imagesToRemove as $filename) {
            $this->item->deleteImageFile($filename);
        }

        $attributes = $this->all();
        $attributes['image_links'] = $this->keptImageLinks();
        /** @var TemporaryUploadedFile $file */
        foreach ($this->images as $file) {
            $originalName = $file->getClientOriginalName();
            if ($this->isDuplicate($originalName, $file)) {
                continue;
            }
            $attributes['image_links'][] = $file->storeAs($this->item->imageDirectory(), $originalName);
        }
        $attributes['image_links'] = array_values(array_unique($attributes['image_links']));

        $this->item->update($attributes);

        event(new ItemChanged($this->item, 'updated'));
    }

    private function isDuplicate(string $originalName, TemporaryUploadedFile $file): bool
    {
        if (empty($this->image_links)) {
            return false;
        }

        $existing = $this->item->imageDirectory().'/'.$originalName;

        return in_array($existing, $this->image_links, true)
            && Storage::exists($existing)
            && Storage::size($existing) === $file->getSize()
            && md5(Storage::get($existing)) === md5($file->get());
    }
}
