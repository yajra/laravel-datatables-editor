<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Editors;

class AuthorizedUsersDataTableEditor extends UsersDataTableEditor
{
    protected array $actionPermissions = [
        'create' => 'create',
        'read' => 'view',
        'edit' => 'update',
        'remove' => 'delete',
        'restore' => 'restore',
        'forceDelete' => 'forceDelete',
        'upload' => 'upload',
        'remove2fa' => 'disableTwoFactor',
        'preview' => 'preview',
    ];
}
