# Laravel DataTables Editor Plugin.

[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-orange.svg)](http://laravel.com)
[![Latest Stable Version](https://img.shields.io/packagist/v/yajra/laravel-datatables-editor.svg)](https://packagist.org/packages/yajra/laravel-datatables-editor)

[![Continuous Integration](https://github.com/yajra/laravel-datatables-editor/actions/workflows/continuous-integration.yml/badge.svg)](https://github.com/yajra/laravel-datatables-editor/actions/workflows/continuous-integration.yml)
[![Static Analysis](https://github.com/yajra/laravel-datatables-editor/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/yajra/laravel-datatables-editor/actions/workflows/static-analysis.yml)

[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/yajra/laravel-datatables-editor/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/yajra/laravel-datatables-editor/?branch=master)
[![Total Downloads](https://img.shields.io/packagist/dt/yajra/laravel-datatables-editor.svg)](https://packagist.org/packages/yajra/laravel-datatables-editor)
[![License](https://img.shields.io/github/license/mashape/apistatus.svg)](https://packagist.org/packages/yajra/laravel-datatables-editor)

This package is a plugin of [Laravel DataTables](https://github.com/yajra/laravel-datatables) for processing [DataTables Editor](https://editor.datatables.net/) library.

> Special thanks to [@bellwood](https://github.com/bellwood) and [@DataTables](https://github.com/datatables) for being [generous](https://github.com/yajra/laravel-datatables/issues/1548) for providing a license to support the development of this package.

**NOTE:** A [premium license](https://editor.datatables.net/purchase/index) is required to be able to use [DataTables Editor](https://editor.datatables.net/) library.

## Requirements

- [Laravel 12.x](https://github.com/laravel/framework)
- [Laravel DataTables 12.x](https://github.com/yajra/laravel-datatables)
- [DataTables 2.x](https://datatables.net)
- [DataTables Editor 2.x](https://editor.datatables.net)

## Documentations

- [Laravel DataTables Editor Manual](https://yajrabox.com/docs/laravel-datatables/editor-installation)
- [Authorize Editor actions with Laravel policies and gates](#optional-action-permissions)
- [jQuery DataTables Editor Manual](https://editor.datatables.net/manual/index)

## Laravel Version Compatibility

| Laravel | Package |
|:--------|:--------|
| 5-10    | 1.x     |
| 11.x    | 11.x    |
| 12.x    | 12.x    |
| 13.x    | 13.x    |

## Features

- DataTables Editor CRUD actions supported.
- Inline editing.
- Bulk edit & delete function.
- CRUD validation.
- CRUD pre / post events hooks.
- Artisan command for DataTables Editor generation.

## Quick Installation

`composer require yajra/laravel-datatables-editor:^13`

And that's it! Start building out some awesome DataTables Editor!

## Optional action permissions

**Existing editors allow every enabled action by default.** Set `$policy` to authorize all actions for one editor, or use `$actionPermissions` to check selected actions. An application's existing model policy alone does not enable Editor checks.

Protect private routes with Laravel's [authentication middleware](https://laravel.com/docs/13.x/authentication#protecting-routes). Use `auth` for the default guard or `auth:staff` for a configured `staff` guard. Laravel passes the user from that guard to the policy.

```php
use App\DataTables\UsersDataTableEditor;
use Illuminate\Support\Facades\Route;

Route::post('/users/editor', UsersDataTableEditor::class)->middleware('auth');
```

### Use a separate Editor policy

Set `$policy` on your editor. Laravel resolves the policy through the service container. No service provider registration is required, and other editors and routes keep their own rules for the same model.

```php
namespace App\DataTables;

use App\Models\User;
use App\Policies\UserEditorPolicy;
use Yajra\DataTables\DataTablesEditor;

class UsersDataTableEditor extends DataTablesEditor
{
    protected $model = User::class;

    protected ?string $policy = UserEditorPolicy::class;
}
```

| Editor action | Default policy method |
|:--------------|:----------------------|
| `create` | `create($actor)` |
| `read` | `view($actor, $record)` |
| `edit` | `update($actor, $record)` |
| `remove` | `delete($actor, $record)` |
| `restore` | `restore($actor, $record)` |
| `forceDelete` | `forceDelete($actor, $record)` |
| `upload` | `upload($actor)` |
| Registered custom action, e.g. `preview` | Same name, e.g. `preview($actor)` |

This policy lets admins create users and lets users view and edit their own record. It assumes the editor cannot change the user's `role`. **Missing methods deny access by default**, even if an application gate has the same name. Laravel's global Gate hooks still run.

```php
namespace App\Policies;

use App\Models\User;

class UserEditorPolicy
{
    public function create(User $actor): bool
    {
        return $actor->role === 'admin';
    }

    public function view(User $actor, User $record): bool
    {
        return $actor->is($record);
    }

    public function update(User $actor, User $record): bool
    {
        return $this->view($actor, $record);
    }
}
```

Editor checks each resolved row separately. If the model has no `restore()` method, Editor also checks `edit` before updating the row. Register custom methods and handler classes in `$customActions` as usual. Editor checks the action before dispatch. Handlers must authorize any individual records they load.

### Override individual actions

Entries in `$actionPermissions` take precedence over the defaults. Add this property to the editor to allow reads without a Gate check, disable deletes and use a different ability for a registered custom action.

```php
protected array $actionPermissions = [
    'read' => true,
    'remove' => false,
    'remove2fa' => 'disableTwoFactor',
];
```

For a string override, Laravel checks the selected policy method first, then a [named gate](https://laravel.com/docs/13.x/authorization#writing-gates) if the method is missing. If neither defines the ability, access is denied by default.

### Use a model policy

Leave `$policy` unset to use Laravel's existing policies and gates for selected actions. For example, Laravel [automatically discovers](https://laravel.com/docs/13.x/authorization#policy-discovery) `App\Policies\UserPolicy` for `App\Models\User`. With the following map, each edit calls `UserPolicy::update($actor, $record)`. Unlisted actions stay allowed.

```php
protected array $actionPermissions = [
    'create' => 'create',
    'read' => 'view',
    'edit' => 'update',
    'remove' => 'delete',
];
```

To use a named gate for just one action, define it in `AppServiceProvider::boot()` and change the `edit` entry to `'edit' => 'editor.users.update'`.

```php
namespace App\Providers;

use App\Policies\UserEditorPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('editor.users.update', [UserEditorPolicy::class, 'update']);
    }
}
```

Use [`Gate::policy()`](https://laravel.com/docs/13.x/authorization#manually-registering-policies) only when you want to change the model policy throughout the application. For uploads and custom actions without a model or editor policy, map the action to a standalone gate.

### Authorization responses

For JSON requests, authentication middleware returns HTTP 401 when authentication is required. On routes open to guests, a mapped ability requires an explicit grant from a gate or policy that accepts a nullable user. A denied permission returns HTTP 403 or the status chosen by the policy, with an Editor error and empty `data`. A denied read returns no partial results. The `unguard()` option only controls mass assignment.

## Bulk action transactions

Create, edit, remove, restore, and force-delete actions roll back the entire batch when authorization, validation or a model hook fails. Rolled-back batches return an empty `data` array. Action transactions preserve an existing caller-owned transaction. Nested rollback requires database savepoint support. `process()` returns the existing error response format for both exceptions and PHP errors.

## Contributing

Please see [CONTRIBUTING](https://github.com/yajra/laravel-datatables-editor/blob/master/.github/CONTRIBUTING.md) for details.

## Security

If you discover any security related issues, please email [aqangeles@gmail.com](mailto:aqangeles@gmail.com) instead of using the issue tracker.

## Credits

- [Arjay Angeles](https://github.com/yajra)
- [All Contributors](https://github.com/yajra/laravel-datatables-editor/graphs/contributors)

## License

The MIT License (MIT). Please see [License File](https://github.com/yajra/laravel-datatables-editor/blob/master/LICENSE.md) for more information.
