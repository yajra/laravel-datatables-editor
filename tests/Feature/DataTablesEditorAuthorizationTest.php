<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Feature;

use Illuminate\Auth\Access\Response;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Yajra\DataTables\Tests\Editors\AuthorizedUsersDataTableEditor;
use Yajra\DataTables\Tests\Editors\UsersDataTableEditor;
use Yajra\DataTables\Tests\Models\User;
use Yajra\DataTables\Tests\Policies\EditorPolicy;
use Yajra\DataTables\Tests\TestCase;

class DataTablesEditorAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(UsersDataTableEditor::class, AuthorizedUsersDataTableEditor::class);
    }

    #[Test]
    public function it_leaves_existing_editors_unchanged_even_with_matching_policies_and_gates(): void
    {
        $this->useSoftDeletes(new UsersDataTableEditor);
        $this->actingAs(new GenericUser(['id' => 99]));
        Gate::policy(User::class, EditorPolicy::class);
        Gate::define('update', fn (GenericUser $user, User $row): bool => false);
        Gate::define('remove2fa', fn (GenericUser $user): bool => false);
        $checked = [];
        Gate::after(function (GenericUser $user, string $ability) use (&$checked) {
            $checked[] = $ability;
        });

        $this->postJson('users', [
            'action' => 'create',
            'data' => [['name' => 'Taylor', 'email' => 'taylor@example.org']],
        ])->assertOk();
        $this->postJson('users', ['action' => 'read', 'ids' => [1]])->assertOk()->assertJsonPath('data.0.id', 1);
        $data = [1 => ['name' => 'Changed']];
        $this->postJson('users', ['action' => 'edit', 'data' => $data])->assertOk();
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Changed']);
        $this->postJson('users', ['action' => 'remove', 'data' => $data])->assertOk();
        $this->assertSoftDeleted('users', ['id' => 1]);
        $this->postJson('users', ['action' => 'restore', 'data' => $data])->assertOk();
        $this->assertNotSoftDeleted('users', ['id' => 1]);
        $this->postJson('users', ['action' => 'forceDelete', 'data' => $data])->assertOk();
        $this->assertDatabaseCount('users', 0);

        Storage::fake('public');
        $this->post('users', ['action' => 'upload', 'upload' => UploadedFile::fake()->create('file.txt')])->assertOk();
        $this->postJson('users', ['action' => 'remove2fa'])->assertOk();
        $this->assertSame([], $checked);
    }

    #[Test]
    public function it_checks_only_the_actions_an_editor_opts_into(): void
    {
        $this->app->instance(UsersDataTableEditor::class, new class extends UsersDataTableEditor
        {
            protected array $actionPermissions = [
                'read' => true,
                'edit' => 'manageAccount',
                'remove' => false,
            ];
        });
        $this->actingAs(new GenericUser(['id' => 99]));
        Gate::policy(User::class, EditorPolicy::class);
        Gate::define('delete', fn (GenericUser $user, User $row): bool => true);
        $this->createUser();
        $edit = ['action' => 'edit', 'data' => [1 => ['name' => 'Changed']]];

        $this->postJson('users', ['action' => 'read', 'ids' => [1]])->assertOk();
        $this->postJson('users', ['action' => 'remove2fa'])->assertOk();
        $this->postJson('users', $edit)->assertForbidden();
        $this->postJson('users', ['action' => 'remove', 'data' => []])->assertForbidden();
        $this->postJson('users', ['action' => 'remove', 'data' => [1 => []]])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Taylor']);

        Gate::define('manageAccount', fn (GenericUser $user, User $row): bool => $row->getKey() === 1);
        $this->postJson('users', $edit)->assertOk()->assertJsonPath('data.0.name', 'Changed');
    }

    public static function rowActions(): iterable
    {
        yield 'read' => ['read', 'view'];
        yield 'edit' => ['edit', 'update'];
        yield 'remove' => ['remove', 'delete'];
        yield 'restore' => ['restore', 'restore'];
        yield 'forceDelete' => ['forceDelete', 'forceDelete'];
    }

    #[DataProvider('rowActions')]
    public function test_denial_on_the_second_row_returns_no_data_and_preserves_both_rows(string $action, string $ability): void
    {
        $this->useSoftDeletes();
        $this->createUser();
        $this->createUser(['name' => 'Jeffrey', 'email' => 'jeffrey@laravel.com']);
        if (in_array($action, ['restore', 'forceDelete'], true)) {
            DB::table('users')->update(['deleted_at' => now()]);
        }

        $before = DB::table('users')->orderBy('id')->get();
        $level = DB::transactionLevel();
        $this->actingAs(new GenericUser(['id' => 1]));
        $checked = [];
        Gate::define($ability, function (GenericUser $user, User $row) use (&$checked): bool {
            $checked[] = $row->getKey();

            return $row->getKey() === $user->getAuthIdentifier();
        });

        $payload = $action === 'read'
            ? ['ids' => [1, 2]]
            : ['data' => [1 => ['name' => 'Changed'], 2 => ['name' => 'Second']]];

        $this->postJson('users', ['action' => $action] + $payload)
            ->assertForbidden()
            ->assertJsonPath('action', $action)
            ->assertJsonPath('data', [])
            ->assertJsonStructure(['error']);

        $this->assertSame([1, 2], $checked);
        $this->assertSame($level, DB::transactionLevel());
        $this->assertEquals($before, DB::table('users')->orderBy('id')->get());
    }

    #[Test]
    public function it_does_not_carry_a_denied_action_into_the_next_request_on_the_same_editor(): void
    {
        $this->useSoftDeletes();
        $this->createUser();
        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('update', fn (GenericUser $user, User $row): bool => true);
        Gate::define('delete', fn (GenericUser $user, User $row): bool => true);
        $data = [1 => ['name' => 'Changed']];

        $this->postJson('users', ['action' => 'restore', 'data' => $data])->assertForbidden();
        $this->postJson('users', ['action' => 'edit', 'data' => $data])->assertOk();
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Changed']);

        $this->postJson('users', ['action' => 'forceDelete', 'data' => $data])->assertForbidden();
        $this->postJson('users', ['action' => 'remove', 'data' => $data])->assertOk();
        $this->assertSoftDeleted('users', ['id' => 1]);
    }

    #[Test]
    public function it_also_checks_update_when_restore_falls_back_to_edit(): void
    {
        $this->createUser();
        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('restore', fn (GenericUser $user, User $row): bool => true);

        $this->postJson('users', ['action' => 'restore', 'data' => [1 => ['name' => 'Changed']]])
            ->assertForbidden()
            ->assertJsonPath('data', []);
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Taylor']);
    }

    #[Test]
    public function it_preserves_a_denial_when_only_the_fallback_edit_is_mapped(): void
    {
        $this->app->instance(UsersDataTableEditor::class, new class extends UsersDataTableEditor
        {
            protected array $actionPermissions = ['edit' => 'update'];
        });
        $this->createUser();
        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('update', fn (GenericUser $user, User $row): bool => false);

        $this->postJson('users', ['action' => 'restore', 'data' => [1 => ['name' => 'Changed']]])
            ->assertForbidden()
            ->assertJsonPath('action', 'restore')
            ->assertJsonPath('data', []);
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Taylor']);
    }

    #[Test]
    public function it_returns_an_editor_error_for_an_empty_policy_denial_message(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('create', fn (GenericUser $user) => Response::denyAsNotFound(''));

        $response = $this->postJson('users', ['action' => 'create'])
            ->assertNotFound()
            ->assertJsonPath('action', 'create')
            ->assertJsonPath('data', []);

        $this->assertStringContainsString('This action is unauthorized.', $response->json('error'));
    }

    #[Test]
    public function it_checks_create_before_validation_and_preserves_the_policy_status(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->postJson('users-unguarded', [
            'action' => 'create',
            'data' => [['name' => 'Taylor', 'email' => 'taylor@example.org']],
        ])->assertForbidden();

        Gate::define('create', fn (GenericUser $user, string $class) => $class === User::class
            ? Response::denyAsNotFound('Unavailable <record>')
            : Response::allow());

        $this->postJson('users', ['action' => 'create', 'data' => [[]]])
            ->assertNotFound()
            ->assertJsonPath('data', [])
            ->assertJsonPath('error', fn (string $error): bool => str_contains($error, 'Unavailable &lt;record&gt;'))
            ->assertJsonMissingPath('fieldErrors');

        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function it_uses_the_guard_selected_by_the_route_for_class_and_row_policies(): void
    {
        config(['auth.guards.staff' => config('auth.guards.web')]);
        $this->app['router']->post('staff/users', UsersDataTableEditor::class)->middleware('auth:staff');
        Gate::policy(User::class, EditorPolicy::class);
        $this->actingAs(new GenericUser(['id' => 99]), 'web');
        $payload = ['action' => 'create', 'data' => [['name' => 'Taylor', 'email' => 'taylor@example.org']]];

        $this->postJson('staff/users', $payload)->assertUnauthorized();
        $this->postJson('users', $payload)->assertForbidden();
        $this->assertDatabaseCount('users', 0);

        Auth::guard('staff')->setUser(new GenericUser(['id' => 1]));
        $this->postJson('staff/users', $payload)->assertOk()->assertJsonPath('data.0.id', 1);
        $this->postJson('staff/users', ['action' => 'read', 'ids' => [1]])
            ->assertOk()
            ->assertJsonPath('data.0.DT_RowId', '1');
    }

    #[Test]
    public function it_defers_guest_access_to_laravel(): void
    {
        $this->createUser();
        $payload = ['action' => 'read', 'ids' => [1]];
        Gate::policy(User::class, EditorPolicy::class);
        $this->postJson('users', $payload)->assertForbidden();

        $edit = ['action' => 'edit', 'data' => [1 => ['name' => 'Guest']]];
        $this->postJson('users', $edit)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Taylor']);

        Gate::define('update', fn (?GenericUser $user, User $row): bool => $user === null && $row->getKey() === 1);
        $this->postJson('users', $edit)
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Guest');
    }

    #[Test]
    public function it_requires_an_upload_ability_before_writing_to_storage(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        Storage::fake('public');
        $this->post('users', ['action' => 'upload', 'upload' => UploadedFile::fake()->create('denied.txt')])
            ->assertForbidden();
        $this->assertSame([], Storage::disk('public')->allFiles());

        Gate::define('upload', fn (GenericUser $user, string $class): bool => $class === User::class);
        $response = $this->post('users', ['action' => 'upload', 'upload' => UploadedFile::fake()->create('allowed.txt')])
            ->assertOk();
        Storage::disk('public')->assertExists($response->json('upload.id'));
    }

    private function useSoftDeletes(?UsersDataTableEditor $editor = null): void
    {
        Schema::table('users', fn ($table) => $table->softDeletes());
        $editor ??= new AuthorizedUsersDataTableEditor;
        $editor->setModel(new class extends User
        {
            use SoftDeletes;

            protected $table = 'users';
        });
        $this->app->instance(UsersDataTableEditor::class, $editor);
    }
}
