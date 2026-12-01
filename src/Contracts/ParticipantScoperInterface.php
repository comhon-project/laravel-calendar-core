<?php

namespace Comhon\Calendar\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\Rules\Exists;

interface ParticipantScoperInterface
{
    /**
     * Scope users that can be associated to an event by the authenticated user.
     *
     * @return void
     */
    public function scope(Exists $query, ?Authenticatable $authUser);
}
