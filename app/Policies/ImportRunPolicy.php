<?php

namespace App\Policies;

use App\Models\ImportRun;
use App\Models\User;

class ImportRunPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Owners see their own runs; admins see everyone's. */
    public function view(User $user, ImportRun $run): bool
    {
        return $user->is_admin || $run->user_id === $user->id;
    }

    /** Mapping and starting is only for the owner of a draft; admins do not start other people's imports. */
    public function update(User $user, ImportRun $run): bool
    {
        return $run->user_id === $user->id && $run->isDraft();
    }

    public function resume(User $user, ImportRun $run): bool
    {
        return $this->view($user, $run) && $run->canResume();
    }

    public function delete(User $user, ImportRun $run): bool
    {
        return $this->view($user, $run) && ! $run->isActive();
    }
}
