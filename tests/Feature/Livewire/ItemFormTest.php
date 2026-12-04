<?php

namespace Tests\Feature\Livewire;

use App\Enums\Assessment;
use App\Enums\Roles;
use App\Livewire\Forms\ItemForm;
use App\Models\Guideline;
use App\Models\Issue;
use App\Models\Item;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class ItemFormTest extends FeatureTestCase
{
    #[Test]
    public function store_saves_uploaded_image_as_path_on_public_disk(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $issue = Issue::factory()->create();
        $component = Livewire::test(ComponentWithForm::class, ['formClass' => ItemForm::class])
            ->set('form.guideline_id', $this->createGuidelineId())
            ->set('form.assessment', Assessment::Fail)
            ->set('form.images', [UploadedFile::fake()->image('screenshot.png')]);

        $component->instance()->form->store($issue);

        $item = Item::where('issue_id', $issue->id)->sole();
        $this->assertSame(["issues/$issue->id/$item->id/screenshot.png"], $item->image_links);
        Storage::disk('public')->assertExists("issues/$issue->id/$item->id/screenshot.png");
    }

    #[Test]
    public function update_removes_existing_image_and_keeps_external_link(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $item = Item::factory()->create(['guideline_id' => $this->createGuidelineId()]);
        $path = "issues/$item->issue_id/$item->id/screenshot.png";
        Storage::disk('public')->put($path, 'image');
        $item->update(['image_links' => [$path, 'https://example.com/external.png']]);
        $form = Livewire::test(ComponentWithForm::class, ['formClass' => ItemForm::class])
            ->set('form.images', [])
            ->instance()->form;
        $form->setModel($item);

        $form->removeExistingImage('screenshot.png');
        $form->update();

        $this->assertSame(['https://example.com/external.png'], $item->fresh()->image_links);
        Storage::disk('public')->assertMissing($path);
    }

    #[Test]
    public function update_removes_link_to_missing_file_and_keeps_external_link(): void
    {
        Storage::fake('public');
        $this->getLoggedInTestUser([Roles::Reviewer]);
        $item = Item::factory()->create(['guideline_id' => $this->createGuidelineId()]);
        $item->update(['image_links' => ["issues/$item->issue_id/$item->id/missing.png", 'https://example.com/external.png']]);
        $form = Livewire::test(ComponentWithForm::class, ['formClass' => ItemForm::class])
            ->set('form.images', [])
            ->instance()->form;
        $form->setModel($item);

        $form->removeExistingImage('missing.png');
        $form->update();

        $this->assertSame(['https://example.com/external.png'], $item->fresh()->image_links);
    }

    private function createGuidelineId(): int
    {
        $id = Guideline::max('id') + 1;
        Guideline::factory()->create(['id' => $id]);

        return $id;
    }
}
