<?php

namespace App\Models;

use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Traits\SchedulableUniqueTrait;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class UlidAppointment extends Model implements SchedulableInterface
{
    use HasUlids;
    use SchedulableUniqueTrait;

    public function getEventName(): string
    {
        return 'ulid appointment';
    }
}
