<?php

namespace Tests\Feature\Providers;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

class DefaultDiskOverrideTest extends FeatureTestCase
{
    #[Test]
    public function the_override_replaces_the_default_disk(): void
    {
        config(['filesystems.default' => 'private', 'filesystems.app_disks.default' => 'previews_private']);

        (new AppServiceProvider($this->app))->register();

        $this->assertSame('previews_private', config('filesystems.default'));
    }

    #[Test]
    public function without_an_override_the_default_disk_is_kept(): void
    {
        config(['filesystems.default' => 'private', 'filesystems.app_disks.default' => null]);

        (new AppServiceProvider($this->app))->register();

        $this->assertSame('private', config('filesystems.default'));
    }
}
