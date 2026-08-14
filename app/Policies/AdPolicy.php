<?php

namespace App\Policies;

use App\Models\Ad;
use App\Models\User;

class AdPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    public function view(User $user, Ad $ad): bool
    {
        return $this->owns($user, $ad);
    }

    public function update(User $user, Ad $ad): bool
    {
        return $this->owns($user, $ad);
    }

    public function delete(User $user, Ad $ad): bool
    {
        return $this->owns($user, $ad);
    }

    private function owns(User $user, Ad $ad): bool
    {
        return $user->id === $ad->user_id;
    }
}
