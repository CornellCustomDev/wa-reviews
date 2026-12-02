<?php

namespace Tests\Feature;

use App\Livewire\Guidelines\Doc;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Files committed under storage/app/reference are read from the "reference" disk,
 * so they stay available when the default disk is a bucket.
 */
class ReferenceFilesTest extends FeatureTestCase
{
    public function test_guidelines_document_renders_when_the_default_disk_is_empty(): void
    {
        Storage::fake();

        Livewire::test(Doc::class)
            ->assertSee('Web accessibility testing guidelines for WCAG 2.2 AA');
    }

    #[DataProvider('referenceFiles')]
    public function test_reference_file_is_on_the_reference_disk(string $path): void
    {
        Storage::disk('reference')->assertExists($path);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function referenceFiles(): array
    {
        return [
            'guidelines document' => ['guidelines.md'],
            'guidelines list' => ['guidelines-list.md'],
        ];
    }
}
