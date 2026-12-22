<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Policies;

use Illuminate\Auth\GenericUser;
use Yajra\DataTables\Tests\Models\User;

class EditorPolicy
{
    public function create(GenericUser $user): bool
    {
        return $user->getAuthIdentifier() === 1;
    }

    public function view(GenericUser $user, User $row): bool
    {
        return $user->getAuthIdentifier() === $row->getKey();
    }
}
