<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Patterns for the absolute URLs our uploads were saved under, each capturing the path on the public disk:
     * an app's own `/storage/` URL (the old production and dev sites, local development) and a Laravel Cloud
     * public bucket address.
     *
     * @var list<string>
     */
    private const array UPLOAD_URL_PATTERNS = [
        '#^https?://[^/]+/storage/(issues/.+)$#',
        '#^https?://fls-[0-9a-f-]+\.laravel\.cloud/(issues/.+)$#',
    ];

    private const array TABLES = ['issues', 'items'];

    public function up(): void
    {
        $this->convertImageLinks($this->toRelativePath(...));
    }

    public function down(): void
    {
        $this->convertImageLinks(
            fn (string $link): string => str_starts_with($link, 'issues/')
                ? Storage::disk('public')->url($link)
                : $link
        );
    }

    /**
     * Returns the path on the public disk for one of our upload URLs, and any other link unchanged.
     */
    private function toRelativePath(string $link): string
    {
        foreach (self::UPLOAD_URL_PATTERNS as $pattern) {
            if (preg_match($pattern, $link, $matches)) {
                return $matches[1];
            }
        }

        return $link;
    }

    /**
     * @param  callable(string): string  $convert
     */
    private function convertImageLinks(callable $convert): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)
                ->select(['id', 'image_links'])
                ->whereNotNull('image_links')
                ->chunkById(500, function ($rows) use ($table, $convert) {
                    foreach ($rows as $row) {
                        $links = json_decode($row->image_links, true);
                        if (! is_array($links)) {
                            continue;
                        }

                        $converted = array_map($convert, $links);
                        if ($converted !== $links) {
                            DB::table($table)->where('id', $row->id)->update(['image_links' => json_encode($converted)]);
                        }
                    }
                });
        }
    }
};
