<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\CalendarEvent;
use App\Models\User;

class CalendarEventPolicy
{
    /**
     * Teachers change the events of their classes, admins those of the school.
     */
    public function update(User $user, CalendarEvent $event): bool
    {
        return $event->space === null
            ? $user->hasRole(Role::Admin)
            : $user->can('manage', $event->space);
    }

    public function delete(User $user, CalendarEvent $event): bool
    {
        return $this->update($user, $event);
    }
}
