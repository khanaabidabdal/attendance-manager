<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DashboardAndExportTest extends TestCase
{
    public function test_dashboard_loads_locally(): void
    {
        $this->get('/')->assertOk()->assertSee('Attendance XML Manager');
    }

    public function test_xml_upload_is_processed(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/valid.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$file]])
            ->assertRedirect('/');

        $this->get('/')->assertSee('Factory1.xml')->assertSee('Attendance records');
    }

    public function test_random_download_token_is_not_authorized_across_sessions(): void
    {
        $this->get('/download/'.str_repeat('a', 36))->assertNotFound();
    }
}
