<?php

namespace Comhon\Calendar\Contracts;

use Comhon\Calendar\Models\Event;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

interface HasScheduleInterface extends HasIdentityInterface
{
    /**
     * @return BelongsToMany<Event, covariant Model, covariant Pivot>
     */
    public function events(): BelongsToMany;
}
