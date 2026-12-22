<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Yajra\DataTables\DataTablesEditor;
use Yajra\DataTables\Tests\Editors\AuthorizedUsersDataTableEditor;
use Yajra\DataTables\Tests\Editors\UsersDataTableEditor;
use Yajra\DataTables\Tests\Models\User;
use Yajra\DataTables\Tests\Policies\EditorPolicy;
use Yajra\DataTables\Tests\Policies\UsersEditorPolicy;
use Yajra\DataTables\Tests\TestCase;

class DataTablesEditorPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(UsersDataTableEditor::class, new class extends UsersDataTableEditor
        {
            protected ?string $policy = UsersEditorPolicy::class;
        });
    }

    #[Test]
    public function it_scopes_the_policy_to_one_editor_and_uses_the_route_guard(): void
    {
        config(['auth.guards.staff' => config('auth.guards.web')]);
        $this->app['router']->post('staff/users', UsersDataTableEditor::class)->middleware('auth:staff');
        $this->app['router']->post('other/users', AuthorizedUsersDataTableEditor::class);
        Gate::policy(User::class, EditorPolicy::class);
        Gate::define('update', fn (GenericUser $user, User $row): bool => false);
        $this->actingAs(new GenericUser(['id' => 99]), 'web');
        $create = ['action' => 'create', 'data' => [['name' => 'Taylor', 'email' => 'taylor@example.org']]];
        $edit = ['action' => 'edit', 'data' => [1 => ['name' => 'Changed']]];

        $this->postJson('staff/users', $create)->assertUnauthorized();
        $this->postJson('users', $create)->assertForbidden();
        Auth::guard('staff')->setUser(new GenericUser(['id' => 1]));
        $this->postJson('staff/users', $create)->assertOk()->assertJsonPath('data.0.id', 1);
        $this->postJson('staff/users', $edit)->assertOk()->assertJsonPath('data.0.name', 'Changed');
        $this->assertSame(EditorPolicy::class, Gate::getPolicyFor(User::class)::class);
        $this->assertFalse(Gate::allows('update', User::firstOrFail()));
        $this->postJson('other/users', $edit)->assertForbidden();
    }

    public static function rowActions(): iterable
    {
        yield 'read' => ['read', ['view', 'view'], 403];
        yield 'edit' => ['edit', ['update', 'update'], 404];
        yield 'restore without soft deletes' => ['restore', ['restore', 'update', 'restore', 'update'], 404];
    }

    #[DataProvider('rowActions')]
    public function test_row_denials_preserve_policy_status_and_roll_back_the_batch(string $action, array $abilities, int $status): void
    {
        $this->createUser();
        $this->createUser(['name' => 'Jeffrey', 'email' => 'jeffrey@example.org']);
        $this->actingAs(new GenericUser(['id' => 1]));
        $checked = [];
        Gate::after(function (GenericUser $user, string $name) use (&$checked) {
            $checked[] = $name;
        });
        $payload = $action === 'read'
            ? ['ids' => [1, 2]]
            : ['data' => [1 => ['name' => 'Changed'], 2 => ['name' => 'Second']]];

        $this->postJson('users', ['action' => $action] + $payload)
            ->assertStatus($status)
            ->assertJsonPath('action', $action)
            ->assertJsonPath('data', []);

        $this->assertSame($abilities, $checked);
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Taylor']);
        $this->assertDatabaseHas('users', ['id' => 2, 'name' => 'Jeffrey']);
    }

    #[Test]
    public function it_uses_distinct_policy_methods_for_soft_deletes_restores_and_permanent_deletes(): void
    {
        Schema::table('users', fn ($table) => $table->softDeletes());
        $this->app->make(UsersDataTableEditor::class)->setModel(new class extends User
        {
            use SoftDeletes;

            protected $table = 'users';
        });
        $this->createUser();
        $this->actingAs(new GenericUser(['id' => 1]));
        $checked = [];
        Gate::after(function (GenericUser $user, string $ability) use (&$checked) {
            $checked[] = $ability;
        });
        $data = [1 => ['name' => 'Taylor']];

        $this->postJson('users', ['action' => 'remove', 'data' => $data])->assertOk();
        $this->assertSoftDeleted('users', ['id' => 1]);
        $this->postJson('users', ['action' => 'restore', 'data' => $data])->assertOk();
        $this->assertNotSoftDeleted('users', ['id' => 1]);
        $this->postJson('users', ['action' => 'forceDelete', 'data' => $data])->assertOk();
        $this->assertDatabaseCount('users', 0);
        $this->assertSame(['delete', 'restore', 'forceDelete'], $checked);
    }

    #[Test]
    public function it_denies_missing_policy_methods_even_when_a_matching_gate_exists(): void
    {
        $this->app->instance(UsersDataTableEditor::class, new class extends UsersDataTableEditor
        {
            protected ?string $policy = EditorPolicy::class;
        });
        $row = $this->createUser();
        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('delete', fn (GenericUser $user, User $row): bool => true);
        Gate::define('forceDelete', fn (GenericUser $user, User $row): bool => true);
        $data = [1 => ['name' => 'Taylor']];

        $this->postJson('users', ['action' => 'remove', 'data' => $data])->assertForbidden();
        $this->postJson('users', ['action' => 'forceDelete', 'data' => $data])->assertForbidden();
        $this->assertModelExists($row);
        $this->assertTrue(Gate::allows('delete', $row));
        $this->assertTrue(Gate::allows('forceDelete', $row));
    }

    #[Test]
    public function it_honors_gate_hooks_and_checks_uploads_before_storage(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        Storage::fake('public');
        $this->post('users', ['action' => 'upload', 'upload' => UploadedFile::fake()->create('denied.txt')])
            ->assertForbidden();
        $this->assertSame([], Storage::disk('public')->allFiles());

        Gate::before(fn (GenericUser $user, string $ability) => $ability === 'upload' ? true : null);
        $response = $this->post('users', ['action' => 'upload', 'upload' => UploadedFile::fake()->create('allowed.txt')])
            ->assertOk();
        Storage::disk('public')->assertExists($response->json('upload.id'));
    }

    #[Test]
    public function it_uses_the_custom_action_name_for_handlers_and_model_less_methods(): void
    {
        $editor = new class extends DataTablesEditor
        {
            protected ?string $policy = UsersEditorPolicy::class;

            protected array $customActions = ['preview'];

            public function preview(Request $request): JsonResponse
            {
                return $this->toJson(['preview']);
            }
        };

        $this->postJson('users', ['action' => 'remove2fa'])->assertForbidden();
        $this->assertSame(['preview'], $editor->process(new Request(['action' => 'preview']))->getData(true)['data']);
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->postJson('users', ['action' => 'remove2fa'])->assertOk()->assertJsonPath('message', '2FA has been removed successfully.');
        $this->assertSame(403, $editor->process(new Request(['action' => 'preview']))->getStatusCode());
    }

    #[Test]
    public function it_gives_explicit_permissions_precedence_over_the_editor_policy(): void
    {
        $this->app->instance(UsersDataTableEditor::class, new class extends UsersDataTableEditor
        {
            protected ?string $policy = UsersEditorPolicy::class;

            protected array $actionPermissions = [
                'read' => true,
                'create' => false,
                'edit' => 'view',
                'remove2fa' => 'disableTwoFactor',
            ];
        });
        $this->createUser();
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->postJson('users', ['action' => 'create'])->assertForbidden();
        $this->postJson('users', ['action' => 'remove2fa'])->assertForbidden();
        $this->postJson('users', ['action' => 'edit', 'data' => [1 => ['name' => 'Owner']]])->assertOk();
        $this->actingAs(new GenericUser(['id' => 2]));
        $this->postJson('users', ['action' => 'read', 'ids' => [1]])->assertOk()->assertJsonPath('data.0.id', 1);
        $this->postJson('users', ['action' => 'edit', 'data' => [1 => ['name' => 'Changed']]])->assertForbidden();
        Gate::define('disableTwoFactor', fn (GenericUser $user): bool => true);
        $this->postJson('users', ['action' => 'remove2fa'])->assertOk();
    }
}
