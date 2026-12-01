<?php

namespace App\Services;

use Comhon\Calendar\Contracts\ParticipantScoperInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\Rules\Exists;

class ParticipantScoperAuth implements ParticipantScoperInterface
{
    public function scope(Exists $query, ?Authenticatable $authUser): void
    {
        $query->where('id', $authUser?->getAuthIdentifier());
    }
}
