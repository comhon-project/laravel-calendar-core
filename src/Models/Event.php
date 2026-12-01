<?php

namespace Comhon\Calendar\Models;

use Carbon\CarbonInterface;
use Comhon\Calendar\Database\Factories\EventFactory;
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
 * @property int|string $creator_id
 * @property Carbon $start_at
 * @property Carbon $end_at
 * @property int $duration
 * @property string|null $cancellation_reason
 * @property int|string|null $schedulable_id
 * @property string|null $schedulable_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Event extends Model
{
    /**
     * @use HasFactory<EventFactory>
     */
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

    /**
     * @return BelongsToMany<Model, $this, EventParticipant>
     */
    public function participants(): BelongsToMany
    {
        /** @var class-string<Model> $participantClass */
        $participantClass = config('calendar-core.participant_model');

        return $this->belongsToMany(
            $participantClass,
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

    /**
     * @return MorphTo<Model, $this>
     */
    public function schedulable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function creator(): BelongsTo
    {
        /** @var class-string<Model> $creatorClass */
        $creatorClass = config('calendar-core.creator_model');

        return $this->belongsTo($creatorClass);
    }

    /**
     * @param  Builder<Event>  $query
     */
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
