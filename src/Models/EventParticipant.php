<?php

namespace Comhon\Calendar\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int|string $participant_id
 * @property int $event_id
 * @property bool|null $accepted
 * @property Carbon|null $accept_choice_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EventParticipant extends Pivot
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string|null
     */
    protected $table = 'calendar_event_participants';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accepted' => 'boolean',
            'accept_choice_at' => 'datetime',
        ];
    }
}
