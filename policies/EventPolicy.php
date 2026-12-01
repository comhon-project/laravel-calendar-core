<?php

namespace App\Policies\Calendar;

use App\Models\User;
use Comhon\Calendar\Models\Event;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Database\Eloquent\Model;

class EventPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     *
     * @param  array<int|string>  $participantIds
     */
    public function viewAny(User $user, array $participantIds): bool
    {
        // TODO put your authorization logic here
        return false;
    }

    /**
     * Determine whether the user can view his events.
     */
    public function viewUserEvents(User $user, Model $eventsUser): bool
    {
        return $user->is($eventsUser);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Event $event): bool
    {
        // TODO put your authorization logic here
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // TODO put your authorization logic here
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Event $event): bool
    {
        return $user->is($event->creator);
    }

    /**
     * Determine whether the user can cancel the event.
     */
    public function cancel(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Event $event): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Event $event): bool
    {
        return false;
    }

    /**
     * Determine whether the user can set accepted status.
     */
    public function accept(User $user, Event $event, Model $participant): bool
    {
        return $user->is($participant) && $event->participants()->whereKey($participant->getKey())->exists();
    }
}
