<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TugasakhirTemplateDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_mahasiswa_sees_template_download_button(): void
    {
        $this->loginAs('mahasiswa');

        $this->get('tugasakhir')
            ->assertOk()
            ->assertSee('Format Laporan Akhir Dapat Diunduh Disini')
            ->assertSee('href="'.asset('templates/template-laporan-akhir.docx').'"', false);
    }

    public function test_template_file_exists_in_public(): void
    {
        $this->assertFileExists(public_path('templates/template-laporan-akhir.docx'));
    }
}
