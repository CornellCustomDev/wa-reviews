<?php

namespace App\Models\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * For a model with an `image_links` attribute, which holds paths on the public disk for uploads
 * and absolute URLs for external links. Adding or removing an upload keeps the files and
 * the attribute in step; the caller saves the model.
 */
trait HasImages
{
    /**
     * @return list<ImageLink>
     */
    public function images(): array
    {
        return ImageLink::list($this->image_links);
    }

    /**
     * The directory on the public disk that holds this model's uploads.
     */
    abstract public function imageDirectory(): string;

    public function imagePath(string $filename): string
    {
        return $this->imageDirectory().'/'.$filename;
    }

    /**
     * Stores an upload under its original name, replacing a file of the same name.
     */
    public function addImage(UploadedFile $file): void
    {
        $path = $file->storeAs($this->imageDirectory(), $file->getClientOriginalName(), 'public');

        if (! in_array($path, $this->image_links ?? [])) {
            $this->image_links = [...$this->image_links ?? [], $path];
        }
    }

    /**
     * Deletes an upload, along with the directories it leaves empty.
     */
    public function removeImage(string $filename): void
    {
        $storage = Storage::disk('public');
        $path = $this->imagePath($filename);

        $this->image_links = array_values(array_diff($this->image_links ?? [], [$path]));
        $storage->delete($path);

        foreach ([$this->imageDirectory(), dirname($this->imageDirectory())] as $directory) {
            if (empty($storage->allFiles($directory))) {
                $storage->deleteDirectory($directory);
            }
        }
    }
}
