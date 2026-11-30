<?php

namespace Tests\Feature;

use App\Repositories\FileStore;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FaviconTest extends TestCase
{
    private string $uploaded;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.local.root' => storage_path('framework/testing/disks/local')]);
        Storage::disk('local')->put('settings.json', '[]');
        $this->uploaded = public_path('uploads/branding/favicon_test_' . getmypid() . '.png');
    }

    protected function tearDown(): void
    {
        @unlink($this->uploaded);
        parent::tearDown();
    }

    public function test_favicon_ico_serves_the_default_without_settings(): void
    {
        $res = $this->get('/favicon.ico');
        $res->assertOk();
        $this->assertSame(file_get_contents(resource_path('branding/favicon-default.ico')), $res->streamedContent() ?: file_get_contents($res->baseResponse->getFile()->getPathname()));
    }

    public function test_favicon_ico_serves_the_favicon_from_settings(): void
    {
        @mkdir(dirname($this->uploaded), 0775, true);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        file_put_contents($this->uploaded, $png);
        (new FileStore('settings.json'))->create(['id' => 'settings', 'favicon' => '/uploads/branding/' . basename($this->uploaded)]);

        $res = $this->get('/favicon.ico');
        $res->assertOk();
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertSame($this->uploaded, $res->baseResponse->getFile()->getPathname());

        // Si el archivo configurado ya no existe, vuelve al favicon por defecto.
        unlink($this->uploaded);
        $this->assertSame(resource_path('branding/favicon-default.ico'), $this->get('/favicon.ico')->baseResponse->getFile()->getPathname());
    }
}
