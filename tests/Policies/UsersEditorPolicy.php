<?php

declare(strict_types=1);

namespace Yajra\DataTables\Tests\Policies;

use Illuminate\Auth\Access\Response;
use Illuminate\Auth\GenericUser;
use Yajra\DataTables\Tests\Models\User;

class UsersEditorPolicy extends EditorPolicy
{
    public function update(GenericUser $user, User $row): Response
    {
        return $this->view($user, $row) ? Response::allow() : Response::denyAsNotFound('Unavailable row');
    }

    public function delete(GenericUser $user, User $row): bool
    {
        return $this->view($user, $row);
    }

    public function restore(GenericUser $user, User $row): bool
    {
        return $user->getAuthIdentifier() === 1;
    }

    public function forceDelete(GenericUser $user, User $row): bool
    {
        return $this->delete($user, $row);
    }

    public function remove2fa(GenericUser $user): bool
    {
        return $user->getAuthIdentifier() === 1;
    }

    public function preview(?GenericUser $user): bool
    {
        return $user === null;
    }
}
