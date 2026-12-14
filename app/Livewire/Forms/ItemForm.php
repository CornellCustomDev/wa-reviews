<?php

namespace App\Livewire\Forms;

use App\Enums\Assessment;
use App\Enums\Impact;
use App\Enums\TestingMethod;
use App\Events\ItemChanged;
use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Concerns\ImageLink;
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

        /** @var TemporaryUploadedFile $file */
        foreach ($this->images as $file) {
            $item->addImage($file);
        }
        $item->save();

        event(new ItemChanged($item, 'created'));
    }

    /**
     * The images as edited so far, without those marked for removal.
     *
     * @return list<ImageLink>
     */
    public function images(): array
    {
        return ImageLink::list($this->image_links);
    }

    /**
     * Marks an uploaded image for removal when the form is saved.
     */
    public function removeExistingImage(string $filename): void
    {
        $path = $this->item->imagePath($filename);
        if (! in_array($path, $this->image_links ?? [])) {
            return;
        }

        $this->image_links = array_values(array_diff($this->image_links, [$path]));
        $this->imagesToRemove[] = $filename;
    }

    public function update(?string $field = null): void
    {
        $this->validate();

        if ($field) {
            $this->item->update([$field => $this->$field]);
            return;
        }

        $this->item->fill($this->all());

        foreach ($this->imagesToRemove as $filename) {
            $this->item->removeImage($filename);
        }
        /** @var TemporaryUploadedFile $file */
        foreach ($this->images as $file) {
            $this->item->addImage($file);
        }
        $this->item->save();

        event(new ItemChanged($this->item, 'updated'));
    }
}
