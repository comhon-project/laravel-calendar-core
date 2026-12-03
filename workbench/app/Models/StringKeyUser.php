<?php

namespace App\Models;

use Comhon\Calendar\Contracts\HasScheduleInterface;
use Comhon\Calendar\Traits\HasScheduleTrait;
use Illuminate\Database\Eloquent\Model;

class StringKeyUser extends Model implements HasScheduleInterface
{
    use HasScheduleTrait;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = ['id', 'name'];

    public function getIdentityColumns(): array
    {
        return ['id', 'name'];
    }
}
