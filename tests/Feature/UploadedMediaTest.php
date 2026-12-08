<?php

namespace Tests\Feature;

use App\Http\Controllers\Controller;
use Tests\TestCase;

class UploadedMediaTest extends TestCase
{
    private ?string $testFile = null;
    private ?string $testDirectory = null;

    protected function tearDown(): void
    {
        if ($this->testFile !== null && is_file($this->testFile)) {
            unlink($this->testFile);
        }

        if ($this->testDirectory !== null && is_dir($this->testDirectory)) {
            rmdir($this->testDirectory);
        }

        $fixtureDirectory = public_path('uploads/test-fixtures');
        if (
            is_dir($fixtureDirectory) &&
            count(scandir($fixtureDirectory)) === 2
        ) {
            rmdir($fixtureDirectory);
        }

        parent::tearDown();
    }

    public function test_uploaded_image_is_served_with_cross_origin_headers(): void
    {
        $directoryName = 'test-' . uniqid();
        $this->testDirectory = public_path('uploads/test-fixtures/' . $directoryName);
        mkdir($this->testDirectory, 0755, true);

        $this->testFile = $this->testDirectory . DIRECTORY_SEPARATOR . 'image.png';
        $image = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/+lcAAAAASUVORK5CYII=',
            true,
        );
        file_put_contents($this->testFile, $image);

        $response = $this->get('/api/media/test-fixtures/' . $directoryName . '/image.png');

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $response->assertHeader('Content-Type', 'image/png');
    }

    public function test_upload_urls_use_the_media_endpoint(): void
    {
        $url = Controller::uploadUrl('laporan/foto bukti.jpg');

        $this->assertStringEndsWith('/api/media/laporan/foto%20bukti.jpg', $url);
    }

    public function test_media_endpoint_falls_back_to_local_uploads_in_production_mode(): void
    {
        $directoryName = 'test-' . uniqid();
        $this->testDirectory = public_path('uploads/test-fixtures/' . $directoryName);
        mkdir($this->testDirectory, 0755, true);

        $this->testFile = $this->testDirectory . DIRECTORY_SEPARATOR . 'image.png';
        file_put_contents(
            $this->testFile,
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/+lcAAAAASUVORK5CYII=',
                true,
            ),
        );

        $originalEnvironment = app()->environment();
        app()->instance('env', 'production');
        try {
            $response = $this->get('/api/media/test-fixtures/' . $directoryName . '/image.png');
        } finally {
            app()->instance('env', $originalEnvironment);
        }

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
