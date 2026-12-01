<?php

namespace Comhon\Calendar\Models;

use Carbon\CarbonInterface;
use Comhon\Calendar\Enums\EventSelection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property int $creator_id
 * @property Carbon $start_at
 * @property Carbon $end_at
 * @property int $duration
 * @property string|null $cancellation_reason
 * @property int|null $schedulable_id
 * @property string|null $schedulable_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Event extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string|null
     */
    protected $table = 'calendar_events';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'start_at',
        'end_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(
            config('calendar-core.participant_model'),
            'calendar_event_participants',
            'event_id',
            'participant_id'
        )->using(EventParticipant::class)
            ->withPivot([
                'accepted',
                'accept_choice_at',
            ])
            ->withTimestamps();
    }

    public function schedulable(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(config('calendar-core.creator_model'));
    }

    public function scopeInPeriod(
        Builder $query,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): void {
        if ($from) {
            $from = $from->copy()->tz('UTC');
            match ($selection) {
                EventSelection::Overlapping => $query->where('end_at', '>', $from),
                EventSelection::StartingFrom => $query->where('start_at', '>=', $from),
                EventSelection::StartingAfter => $query->where('start_at', '>', $from),
            };
        }
        if ($to) {
            $query->where('start_at', '<', $to->copy()->tz('UTC'));
        }
    }
}
