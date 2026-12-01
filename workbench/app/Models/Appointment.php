<?php

namespace App\Models;

use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Traits\SchedulableUniqueTrait;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model implements SchedulableInterface
{
    /**
     * @use HasFactory<AppointmentFactory>
     */
    use HasFactory;

    use SchedulableUniqueTrait;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [];

    public function getEventName(): string
    {
        return 'appointment';
    }
}
