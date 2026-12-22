<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Yajra\DataTables\DataTablesEditor;
use Yajra\DataTables\Tests\Editors\AuthorizedUsersDataTableEditor;
use Yajra\DataTables\Tests\Editors\Remove2FA;
use Yajra\DataTables\Tests\Editors\UsersDataTableEditor;
use Yajra\DataTables\Tests\Models\User;
use Yajra\DataTables\Tests\TestCase;

class DataTablesEditorCustomAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(UsersDataTableEditor::class, AuthorizedUsersDataTableEditor::class);
    }

    #[Test]
    public function it_uses_the_configured_ability_for_a_custom_action(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('disableTwoFactor', fn (GenericUser $user, string $class): bool => $class === User::class);

        $this->postJson('users', ['action' => 'remove2fa'])
            ->assertOk()
            ->assertJsonPath('message', '2FA has been removed successfully.');
    }

    #[Test]
    public function it_authorizes_custom_handlers_before_resolving_them(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        $resolved = false;
        $this->app->beforeResolving(Remove2FA::class, function () use (&$resolved) {
            $resolved = true;
        });

        $this->postJson('users', ['action' => 'remove2fa'])->assertForbidden();
        $this->assertFalse($resolved);
    }

    #[Test]
    public function it_authorizes_custom_methods_against_the_configured_model_class(): void
    {
        $editor = new class extends AuthorizedUsersDataTableEditor
        {
            protected array $customActions = ['preview'];

            public int $calls = 0;

            public function preview(Request $request): JsonResponse
            {
                return $this->toJson(['calls' => ++$this->calls]);
            }
        };
        $editor->setModel(new User);
        $this->app->instance(UsersDataTableEditor::class, $editor);
        $this->actingAs(new GenericUser(['id' => 1]));

        $this->postJson('users', ['action' => 'preview'])->assertForbidden();
        $this->assertSame(0, $editor->calls);

        Gate::define('preview', fn (GenericUser $user, string $class): bool => $class === User::class);
        $this->postJson('users', ['action' => 'preview'])->assertOk()->assertJsonPath('data.calls', 1);
    }

    #[Test]
    public function it_uses_a_standalone_gate_when_the_custom_action_has_no_model(): void
    {
        $editor = new class extends DataTablesEditor
        {
            protected array $customActions = ['remove2fa' => Remove2FA::class];

            protected array $actionPermissions = ['remove2fa' => 'disableTwoFactor'];
        };
        $request = new Request(['action' => 'remove2fa']);

        $this->assertSame(403, $editor->process($request)->getStatusCode());

        $this->actingAs(new GenericUser(['id' => 1]));
        Gate::define('disableTwoFactor', fn (GenericUser $user): bool => true);
        $this->assertSame(200, $editor->process($request)->getStatusCode());
    }

    #[Test]
    public function it_authorizes_methods_added_to_the_action_list_and_preserves_authentication_exceptions(): void
    {
        $editor = new class extends AuthorizedUsersDataTableEditor
        {
            protected array $actions = ['preview'];

            public function preview(Request $request): JsonResponse
            {
                auth()->authenticate();

                return $this->toJson([]);
            }
        };
        $this->app->instance(UsersDataTableEditor::class, $editor);
        $this->postJson('users', ['action' => 'preview'])->assertForbidden();

        Gate::define('preview', fn (?GenericUser $user): bool => true);
        $this->postJson('users', ['action' => 'preview'])->assertUnauthorized();
    }

    public static function allowedPreviewPermissions(): iterable
    {
        yield 'no permissions' => [[]];
        yield 'only another action is mapped' => [['read' => 'view']];
        yield 'explicitly allowed' => [['preview' => true]];
    }

    #[DataProvider('allowedPreviewPermissions')]
    public function test_allowed_actions_keep_editor_errors_for_auth_exceptions(array $permissions): void
    {
        $this->bindPreviewEditor($permissions);
        $this->assertPreviewReturnsEditorError();

        $this->actingAs(new GenericUser(['id' => 1]));
        $this->assertPreviewReturnsEditorError();
    }

    #[Test]
    public function it_resets_permission_handling_after_a_denial_on_the_same_editor(): void
    {
        $this->bindPreviewEditor(['create' => 'create']);
        $this->postJson('users', ['action' => 'create'])->assertForbidden();

        $this->assertPreviewReturnsEditorError();
    }

    private function assertPreviewReturnsEditorError(): void
    {
        $this->postJson('users', ['action' => 'preview'])
            ->assertBadRequest()
            ->assertJsonPath('action', 'preview')
            ->assertJsonPath('data', [])
            ->assertJsonStructure(['error']);
    }

    private function bindPreviewEditor(array $permissions): void
    {
        $editor = new class($permissions) extends UsersDataTableEditor
        {
            protected array $customActions = ['preview'];

            public function __construct(array $permissions)
            {
                $this->actionPermissions = $permissions;
            }

            public function preview(Request $request): JsonResponse
            {
                auth()->authenticate();
                Gate::authorize('previewDetails');

                return $this->toJson([]);
            }
        };
        $this->app->instance(UsersDataTableEditor::class, $editor);
    }
}
