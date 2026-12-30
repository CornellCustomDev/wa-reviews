<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * One entry of an `image_links` column, resolved for display.
 */
final readonly class ImageLink
{
    /**
     * Every upload's path on the uploads disk starts with this, which tells it apart from an external link.
     */
    public const string UPLOAD_PREFIX = 'issues/';

    public function __construct(
        public string $url,
        public string $name,
        public string $extension,
        public bool $isUpload,
    ) {}

    /**
     * Resolves a stored value: a path on the uploads disk for an upload, or an external link (from checklist imports).
     */
    public static function from(string $link): self
    {
        $isUpload = str_starts_with($link, self::UPLOAD_PREFIX);

        return new self(
            url: $isUpload ? self::disk()->url($link) : $link,
            name: pathinfo($link, PATHINFO_BASENAME),
            extension: pathinfo($link, PATHINFO_EXTENSION),
            isUpload: $isUpload,
        );
    }

    /**
     * The disk that uploads are stored on, named by `filesystems.app_disks.uploads`.
     */
    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.app_disks.uploads'));
    }

    /**
     * @param  array<string>|null  $links  The value of an `image_links` attribute.
     * @return list<self>
     */
    public static function list(?array $links): array
    {
        return array_map(self::from(...), array_values($links ?? []));
    }
}
