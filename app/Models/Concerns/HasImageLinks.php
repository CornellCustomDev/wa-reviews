<?php

namespace App\Models\Concerns;

use App\Models\Issue;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Files attached to a record through its `image_links` attribute.
 *
 * A link is either an external URL (imported checklists) or the path of an uploaded file on the default
 * disk, relative to the disk root. Uploaded files are private: they are reached through a route that
 * authorizes the viewer and redirects to a short-lived temporary URL, so no URL is ever stored.
 */
trait HasImageLinks
{
    /**
     * How long a temporary URL stays valid. It is only ever handed out in a redirect, so it needs to
     * outlive little more than the request that follows it.
     */
    public const int IMAGE_URL_MINUTES = 10;

    /**
     * The directory on the default disk that holds this record's uploaded files.
     */
    abstract public function imageDirectory(): string;

    /**
     * The issue whose view policy governs access to this record's files.
     */
    abstract public function imageIssue(): Issue;

    /**
     * A lasting, access-controlled URL for one of this record's uploaded files.
     */
    abstract protected function imageRoute(string $filename): string;

    /**
     * A lasting URL for one of this record's uploaded files that carries its own signature, so it opens
     * without an account.
     */
    abstract protected function sharedImageRoute(string $filename): string;

    public static function isExternalImageLink(string $link): bool
    {
        return Str::startsWith(strtolower($link), ['http://', 'https://']);
    }

    /**
     * Whether a link is an uploaded file that belongs to this record. A path that points anywhere other
     * than the record's own directory is never served, whatever ended up in `image_links`.
     */
    public function ownsImagePath(string $link): bool
    {
        return ! static::isExternalImageLink($link)
            && dirname($link) === $this->imageDirectory()
            && in_array($link, $this->image_links ?? [], true);
    }

    /**
     * A URL that can be stored, exported or left open in a page: external links as they are, uploaded
     * files as the route that checks access on every request.
     */
    public function imageUrl(string $link): ?string
    {
        if (static::isExternalImageLink($link)) {
            return $link;
        }

        return $this->ownsImagePath($link) ? $this->imageRoute(basename($link)) : null;
    }

    /**
     * @return array<string, string> Lasting URLs keyed by their link, without links that can't be served
     */
    public function imageUrls(): array
    {
        $urls = [];
        foreach ($this->image_links ?? [] as $link) {
            if ($url = $this->imageUrl($link)) {
                $urls[$link] = $url;
            }
        }

        return $urls;
    }

    /**
     * A URL for exports and printed reports, which are read by people without an account: external
     * links as they are, uploaded files as a signed route that never expires.
     */
    public function sharedImageUrl(string $link): ?string
    {
        if (static::isExternalImageLink($link)) {
            return $link;
        }

        return $this->ownsImagePath($link) ? $this->sharedImageRoute(basename($link)) : null;
    }

    /**
     * @return array<string, string> Signed URLs keyed by their link, without links that can't be served
     */
    public function sharedImageUrls(): array
    {
        $urls = [];
        foreach ($this->image_links ?? [] as $link) {
            if ($url = $this->sharedImageUrl($link)) {
                $urls[$link] = $url;
            }
        }

        return $urls;
    }

    /**
     * The signature covers the path only, so a shared link keeps working when the site changes host.
     *
     * @param  array<int, int|string>  $parameters
     */
    protected function signedImageRoute(string $name, array $parameters): string
    {
        return url(URL::signedRoute($name, $parameters, absolute: false));
    }

    /**
     * A short-lived URL to an uploaded file, for the current user only if they may view the issue. A
     * request that arrived through a signed link has already proved its right to the file.
     */
    public function temporaryImageUrl(string $filename, bool $viaSignedLink = false): ?string
    {
        $path = $this->imageDirectory().'/'.basename($filename);

        if (! $this->ownsImagePath($path) || (! $viaSignedLink && Gate::denies('view', $this->imageIssue()))) {
            return null;
        }

        return Storage::temporaryUrl($path, now()->addMinutes(static::IMAGE_URL_MINUTES));
    }

    /**
     * Delete an uploaded file, and the record's directories once they are empty.
     */
    public function deleteImageFile(string $filename): void
    {
        $directory = $this->imageDirectory();
        Storage::delete($directory.'/'.basename($filename));

        while (substr_count($directory, '/') >= 1 && empty(Storage::allFiles($directory))) {
            Storage::deleteDirectory($directory);
            $directory = dirname($directory);
        }
    }
}
