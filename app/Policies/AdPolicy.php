<?php

namespace App\Policies;

use App\Models\Ad;
use App\Models\User;

class AdPolicy
{

    public function view(User $user, Ad $ad): bool
    {
        return $user->id === $ad->user_id || $user->isAdmin();
    }


    public function update(User $user, Ad $ad): bool
    {
        return $user->id === $ad->user_id || $user->isAdmin();
    }


    public function delete(User $user, Ad $ad): bool
    {
        return $user->id === $ad->user_id || $user->isAdmin();
    }
}
