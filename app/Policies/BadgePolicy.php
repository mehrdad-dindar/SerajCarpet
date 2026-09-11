<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Badge;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class BadgePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Badge $badge): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Badge $badge): bool
    {
        return true;
    }

    public function delete(User $user, Badge $badge): bool
    {
        return true;
    }

    public function deleteAny(User $user): bool
    {
        return true;
    }
}
