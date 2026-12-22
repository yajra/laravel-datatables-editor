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

Existing editors keep their current behavior. Each enabled action defaults to `true` (allowed), even when the application has a matching policy. Protect private routes with Laravel's [authentication middleware](https://laravel.com/docs/13.x/authentication#protecting-routes). Use `auth` for the default guard or a configured guard such as `auth:staff`.

```php
use App\DataTables\UsersDataTableEditor;
use Illuminate\Support\Facades\Route;

Route::post('/users/editor', UsersDataTableEditor::class)->middleware('auth:staff');
```

To opt in, map Editor action names to [Laravel abilities](https://laravel.com/docs/13.x/authorization) on your editor. You can configure just one action or use the full mapping below.

```php
protected array $actionPermissions = [
    'create' => 'create',
    'read' => 'view',
    'edit' => 'update',
    'remove' => 'delete',
    'restore' => 'restore',
    'forceDelete' => 'forceDelete',
    'upload' => 'upload',
    'remove2fa' => 'disableTwoFactor', // A registered custom action
];
```

- Omit an action or set it to `true` to leave it allowed without a Gate check. Set it to `false` to deny it.
- A string calls Laravel Gate with the user selected by the route middleware. An undefined ability denies access. Guests need an explicit grant from a gate or policy that accepts a nullable user.
- `read`, `edit`, `remove`, `restore` and `forceDelete` check each resolved row. `create`, `upload` and custom actions check the model class. Uploads and custom actions without a model use a standalone gate.
- Register custom methods and handler classes in `$customActions` as usual. Editor checks the configured ability before dispatch. The handler must also authorize any individual records it loads.

For JSON requests, authentication middleware returns HTTP 401 when authentication is required. A denied permission returns HTTP 403 or the status chosen by the policy, with an Editor error and empty `data`. A denied read returns no partial results. The `unguard()` option only controls mass assignment.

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
