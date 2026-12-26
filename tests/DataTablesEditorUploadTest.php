<?php

namespace Yajra\DataTables\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\Tests\Editors\UsersDataTableEditor;

class DataTablesEditorUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** @test */
    public function it_rejects_upload_field_names_that_have_no_rules()
    {
        $this->useUploadRules();

        foreach (['unknown', null, '', 'Avatar', 'avatar.0'] as $field) {
            $payload = array_filter([
                'action' => 'upload',
                'uploadField' => $field,
                'upload' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
            ], function ($value) { return $value !== null; });

            $response = $this->post('users', $payload);
            $json = $response->json();

            $this->assertEquals(
                'Uploads are not allowed for this field.',
                $json['fieldErrors'][0]['status'],
                "Expected rejection for field: " . var_export($field, true)
            );
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /** @test */
    public function it_applies_the_rules_of_a_known_upload_field()
    {
        $this->useUploadRules();

        $response = $this->post('users', [
            'action' => 'upload',
            'uploadField' => 'avatar',
            'upload' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
        ]);

        $json = $response->json();
        $this->assertEquals('avatar', $json['fieldErrors'][0]['name']);

        $response = $this->post('users', [
            'action' => 'upload',
            'uploadField' => 'avatar',
            'upload' => UploadedFile::fake()->create('photo.png', 1, 'image/png'),
        ]);

        $response->assertStatus(200);
        $json = $response->json();

        Storage::disk('public')->assertExists($json['upload']['id']);
    }

    /** @test */
    public function it_keeps_accepting_uploads_when_an_editor_defines_no_rules()
    {
        $response = $this->post('users', [
            'action' => 'upload',
            'uploadField' => 'anything',
            'upload' => UploadedFile::fake()->create('file.txt'),
        ]);

        $response->assertStatus(200);
        $json = $response->json();

        Storage::disk('public')->assertExists($json['upload']['id']);
    }

    private function useUploadRules()
    {
        $this->app->instance(UsersDataTableEditor::class, new class extends UsersDataTableEditor
        {
            public function uploadRules(): array
            {
                return ['avatar' => 'required|mimes:png'];
            }
        });
    }
}
