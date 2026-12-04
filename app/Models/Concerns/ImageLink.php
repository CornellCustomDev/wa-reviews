<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Storage;

/**
 * One entry of an `image_links` column, resolved for display.
 */
final readonly class ImageLink
{
    /**
     * Every upload's path on the public disk starts with this, which tells it apart from an external link.
     */
    public const string UPLOAD_PREFIX = 'issues/';

    public function __construct(
        public string $url,
        public string $name,
        public string $extension,
        public bool $isUpload,
    ) {}

    /**
     * Resolves a stored value: a path on the public disk for an upload, or an external link (from checklist imports).
     */
    public static function from(string $link): self
    {
        $isUpload = str_starts_with($link, self::UPLOAD_PREFIX);

        return new self(
            url: $isUpload ? Storage::disk('public')->url($link) : $link,
            name: pathinfo($link, PATHINFO_BASENAME),
            extension: pathinfo($link, PATHINFO_EXTENSION),
            isUpload: $isUpload,
        );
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
