<?php

namespace App\Models;

use Comhon\Calendar\Contracts\HasScheduleInterface;
use Comhon\Calendar\Traits\HasScheduleTrait;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class UuidUser extends Model implements HasScheduleInterface
{
    use HasScheduleTrait;
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['name'];

    public function getIdentityColumns(): array
    {
        return ['id', 'name'];
    }
}
