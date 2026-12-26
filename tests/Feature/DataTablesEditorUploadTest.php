<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Yajra\DataTables\Tests\Editors\UsersDataTableEditor;
use Yajra\DataTables\Tests\TestCase;

class DataTablesEditorUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    #[Test]
    public function it_rejects_upload_field_names_that_have_no_rules(): void
    {
        $this->useUploadRules();

        foreach (['unknown', null, '', 'Avatar', 'avatar.0'] as $field) {
            $this->post('users', array_filter([
                'action' => 'upload',
                'uploadField' => $field,
                'upload' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
            ], fn ($value) => $value !== null))
                ->assertJsonPath('fieldErrors.0.status', 'Uploads are not allowed for this field.');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    public function it_applies_the_rules_of_a_known_upload_field(): void
    {
        $this->useUploadRules();

        $this->post('users', [
            'action' => 'upload',
            'uploadField' => 'avatar',
            'upload' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
        ])->assertJsonPath('fieldErrors.0.name', 'avatar');

        $response = $this->post('users', [
            'action' => 'upload',
            'uploadField' => 'avatar',
            'upload' => UploadedFile::fake()->create('photo.png', 1, 'image/png'),
        ])->assertOk();

        Storage::disk('public')->assertExists($response->json('upload.id'));
    }

    #[Test]
    public function it_keeps_accepting_uploads_when_an_editor_defines_no_rules(): void
    {
        $response = $this->post('users', [
            'action' => 'upload',
            'uploadField' => 'anything',
            'upload' => UploadedFile::fake()->create('file.txt'),
        ])->assertOk();

        Storage::disk('public')->assertExists($response->json('upload.id'));
    }

    private function useUploadRules(): void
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
