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

**Authorization is opt-in for each action.** Omit an action from `$actionPermissions` or set it to `true` to allow it without a Gate check, even if a matching policy exists. Set it to `false` to deny it, or use a Laravel ability name to check permission.

Protect private routes with Laravel's [authentication middleware](https://laravel.com/docs/13.x/authentication#protecting-routes). Use `auth` for the default guard or `auth:staff` for a configured `staff` guard. Laravel passes the user from that guard to the policy.

```php
use App\DataTables\UsersDataTableEditor;
use Illuminate\Support\Facades\Route;

Route::post('/users/editor', UsersDataTableEditor::class)->middleware('auth');
```

### Use a model policy

In `UsersDataTableEditor`, set `$model` to the model you edit. Map each Editor action to the ability you want Laravel to check. You can use just the entries you need.

```php
namespace App\DataTables;

use App\Models\User;
use Yajra\DataTables\DataTablesEditor;

class UsersDataTableEditor extends DataTablesEditor
{
    protected $model = User::class;

    protected array $actionPermissions = [
        'create' => 'create',
        'read' => 'view',
        'edit' => 'update',
        'remove' => 'delete',
        'restore' => 'restore',
        'forceDelete' => 'forceDelete',
        'upload' => 'upload',
        'remove2fa' => 'disableTwoFactor', // If registered in $customActions
    ];
}
```

Laravel [automatically discovers](https://laravel.com/docs/13.x/authorization#policy-discovery) `App\Policies\UserPolicy` for `App\Models\User`. For each edited row, Editor calls `Gate::authorize('update', $record)`. Laravel then calls `UserPolicy::update($actor, $record)`. For `create`, Editor passes `User::class` and the policy receives only the authenticated user.

This example lets admins create users and lets users edit their own record. It assumes the editor cannot change the user's `role`. Implement the other abilities you map, since an undefined ability denies access.

```php
namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function create(User $actor): bool
    {
        return $actor->role === 'admin';
    }

    public function update(User $actor, User $record): bool
    {
        return $actor->is($record);
    }
}
```

- `read`, `edit`, `remove`, `restore` and `forceDelete` check each resolved row. If the model has no `restore()` method, Editor also checks `edit` before updating the row.
- `create`, `upload` and custom actions check the model class. Uploads and custom actions without a model use a standalone gate.
- Register custom methods and handler classes in `$customActions` as usual. For example, Editor calls `UserPolicy::disableTwoFactor($actor)` before dispatching `remove2fa`. The handler must also authorize any individual records it loads.

### Use a separate Editor policy

To keep `UserPolicy` in place and apply a different rule to edits made through Editor, define a [named gate](https://laravel.com/docs/13.x/authorization#writing-gates) in `AppServiceProvider::boot()`.

```php
namespace App\Providers;

use App\Policies\EditorPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('editor.users.update', [EditorPolicy::class, 'update']);
    }
}
```

Change just the `edit` entry above to `'edit' => 'editor.users.update'`. Laravel will call `EditorPolicy::update($actor, $record)` for that action. Other callers of the `update` ability still use `UserPolicy`.

If `EditorPolicy` should handle `User` authorization **throughout the application**, [register it as the model policy](https://laravel.com/docs/13.x/authorization#manually-registering-policies). Replace the `Gate::define(...)` line in `boot()` with the following call and keep `'edit' => 'update'`. This replaces the discovered `UserPolicy`.

```php
Gate::policy(\App\Models\User::class, EditorPolicy::class);
```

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
