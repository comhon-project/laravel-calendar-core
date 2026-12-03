<?php

namespace Comhon\Calendar\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\DTO\SchedulableSerie;
use Comhon\Calendar\Enums\EventSelection;
use Comhon\Calendar\Events\EventRescheduled;
use Comhon\Calendar\Events\ParticipantsAttached;
use Comhon\Calendar\Events\ParticipantsDetached;
use Comhon\Calendar\Events\ParticipationStatusSet;
use Comhon\Calendar\Exceptions\InvalidPeriodException;
use Comhon\Calendar\Exceptions\InvalidSchedulableException;
use Comhon\Calendar\Exceptions\NotParticipantException;
use Comhon\Calendar\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EventService
{
    /**
     * @return Builder<Event>
     */
    public function getSchedulableEventsQuery(
        SchedulableInterface $schedulable,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Builder {
        if (! $schedulable instanceof Model) {
            throw InvalidSchedulableException::notEloquentModel($schedulable);
        }

        return Event::whereHasMorph(
            'schedulable',
            get_class($schedulable),
            fn ($query) => $query->where($schedulable->getKeyName(), $schedulable->getKey())
        )->inPeriod($from, $to, $selection);
    }

    /**
     * @return Builder<Event>
     */
    public function getSchedulableSerieEventsQuery(
        SchedulableSerie $schedulableSerie,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Builder {
        $relationship = $schedulableSerie->getSerieRelation();
        $relatedModel = $relationship->getRelated();

        return Event::whereHasMorph(
            'schedulable',
            get_class($relatedModel),
            fn ($query) => $query->whereIn($relatedModel->getKeyName(), $relationship->select($relatedModel->getKeyName()))
        )->inPeriod($from, $to, $selection);
    }

    /**
     * @param  Carbon|null  $syncFrom  if specified, retrieve only events that have been attached after the given date
     * @return Builder<Event>
     */
    public function getParticipantEventsQuery(
        Model $participant,
        SchedulableInterface|SchedulableSerie $schedulable,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?CarbonInterface $syncFrom = null
    ): Builder {
        $query = $schedulable instanceof SchedulableSerie
            ? $this->getSchedulableSerieEventsQuery($schedulable, $from, $to)
            : $this->getSchedulableEventsQuery($schedulable, $from, $to);

        return $query->whereHas('participants', function ($query) use ($participant, $syncFrom) {
            $query->where($participant->getKeyName(), $participant->getKey())
                ->when($syncFrom, fn ($query) => $query->where('calendar_event_participants.created_at', '>=', $syncFrom));
        });
    }

    /**
     * Load participants count and participants (ordered by attachment date) on each given event,
     * in two queries whatever the number of events.
     *
     * @param  Collection<int, Event>|Event  $events
     * @param  int|null  $limit  maximum number of participants loaded on each event, null to load all of them
     * @param  array<int, string>  $columns  participant columns to select
     */
    public function loadParticipants(Collection|Event $events, ?int $limit = null, array $columns = ['*']): void
    {
        $collection = new EloquentCollection($events instanceof Event ? [$events] : $events->all());
        if ($collection->isEmpty()) {
            return;
        }
        $collection->loadCount('participants');

        $relation = (new Event)->participants();
        $participantTable = $relation->getRelated()->getTable();
        $pivotTable = $relation->getTable();
        $columns = array_map(fn ($column) => "$participantTable.$column", $columns);

        $collection->load([
            'participants' => function (Relation $query) use ($columns, $pivotTable, $limit) {
                $query->select($columns)
                    ->orderBy("$pivotTable.created_at")
                    ->orderBy("$pivotTable.participant_id");

                if ($limit !== null) {
                    $query->limit($limit);
                }
            },
        ]);
    }

    /**
     * attach given participants to event (keep existing participants unchanged).
     *
     * @template TParticipantId of int|string
     *
     * @param  array<TParticipantId>|Collection<int, TParticipantId>  $participantIds
     * @return Collection<int, TParticipantId> participants who have actually been attached.
     */
    public function syncParticipants(Event $event, array|Collection $participantIds, bool $accepted = false, bool $fireEvent = true): Collection
    {
        return DB::transaction(function () use ($event, $participantIds, $accepted, $fireEvent) {
            // lock the event row so concurrent syncs on the same event wait for each other
            Event::withTrashed()->whereKey($event->getKey())->lockForUpdate()->exists();

            $participantModel = $event->participants()->getRelated();
            $participantKeyName = $participantModel->getKeyName();
            $alreadyAttachedIds = $event->participants()->whereIn($participantKeyName, $participantIds)->pluck($participantKeyName);
            $toAttachIds = collect($participantIds)->diff($alreadyAttachedIds)->values();

            if ($toAttachIds->isNotEmpty()) {
                $event->participants()->syncWithoutDetaching(
                    $toAttachIds->mapWithKeys(fn ($id) => [$id => [
                        'accepted' => $accepted ?: null,
                        'accept_choice_at' => $accepted ? Carbon::now() : null,
                    ]])->all()
                );
                if ($fireEvent) {
                    ParticipantsAttached::dispatch($event, $participantModel->newQuery()->findOrFail($toAttachIds), $accepted);
                }
            }

            return $toAttachIds;
        });
    }

    /**
     * attach given participants (keep unreferenced participants).
     *
     * @template TParticipantId of int|string
     *
     * @param  Builder<Event>  $eventQuery
     * @param  array<TParticipantId>|Collection<int, TParticipantId>  $participantIds
     * @return Collection<int, TParticipantId> participants who have actually been attached.
     */
    public function syncParticipantsFromQuery(
        Builder $eventQuery,
        array|Collection $participantIds,
        bool $accepted = false,
    ): Collection {
        $attached = collect();

        DB::transaction(function () use ($eventQuery, $participantIds, $accepted, &$attached) {
            foreach ($eventQuery->lazyById() as $event) {
                $attachedEvent = $this->syncParticipants($event, $participantIds, $accepted, false);
                $attached->push(...$attachedEvent);
            }
            $attached = $attached->uniqueStrict()->values();
        });

        return $attached;
    }

    /**
     * detach given participants from event.
     *
     * @template TParticipantId of int|string
     *
     * @param  array<TParticipantId>|Collection<int, TParticipantId>  $participantIds
     * @return Collection<int, TParticipantId> participants who have actually been detached.
     */
    public function detachParticipants(Event $event, array|Collection $participantIds, bool $fireEvent = true): Collection
    {
        $participantKeyName = $event->participants()->getRelated()->getKeyName();
        $toDetach = $event->participants()->whereIn($participantKeyName, $participantIds)->get();

        if ($toDetach->isNotEmpty()) {
            DB::transaction(function () use ($event, $toDetach, $fireEvent) {
                $event->participants()->detach($toDetach);
                if ($fireEvent) {
                    ParticipantsDetached::dispatch($event, $toDetach);
                }
            });
        }

        // keep the same order as $participantIds
        return collect($participantIds)->intersect($toDetach->pluck($participantKeyName))->values();
    }

    /**
     * @template TParticipantId of int|string
     *
     * @param  Builder<Event>  $eventQuery
     * @param  array<TParticipantId>|Collection<int, TParticipantId>  $participantIds
     * @return Collection<int, TParticipantId>
     */
    public function detachParticipantsFromQuery(Builder $eventQuery, array|Collection $participantIds): Collection
    {
        $detached = collect();

        DB::transaction(function () use ($eventQuery, $participantIds, &$detached) {
            foreach ($eventQuery->lazyById() as $event) {
                $detachedEvent = $this->detachParticipants($event, $participantIds, false);
                $detached->push(...$detachedEvent);
            }
            $detached = $detached->uniqueStrict()->values();
        });

        return $detached;
    }

    public function reschedule(Event $event, CarbonInterface $startAt, CarbonInterface $endAt): void
    {
        if ($endAt <= $startAt) {
            throw InvalidPeriodException::endNotAfterStart($startAt, $endAt);
        }
        DB::transaction(function () use ($event, $startAt, $endAt) {
            $event->update([
                'start_at' => $startAt->copy()->tz('UTC'),
                'end_at' => $endAt->copy()->tz('UTC'),
            ]);
            EventRescheduled::dispatch($event);
        });
    }

    public function setParticipationStatus(Event $event, Model $participant, bool $accept, bool $fireEvent = true): void
    {
        DB::transaction(function () use ($event, $participant, $accept, $fireEvent) {
            // lock the pivot row so a concurrent detach waits until the status is set
            $isParticipant = $event->participants()->newPivotStatementForId($participant->getKey())->lockForUpdate()->exists();
            if (! $isParticipant) {
                throw NotParticipantException::forEvent($event, $participant);
            }
            $event->participants()->updateExistingPivot($participant->getKey(), [
                'accepted' => $accept,
                'accept_choice_at' => Carbon::now(),
            ]);
            if ($fireEvent) {
                ParticipationStatusSet::dispatch($event, $participant, $accept);
            }
        });
    }

    /**
     * Mass update: no event is dispatched.
     *
     * @param  Builder<Event>  $eventQuery
     */
    public function setParticipationStatusFromQuery(Builder $eventQuery, Model $participant, bool $accept): void
    {
        $relation = (new Event)->participants();
        $now = Carbon::now();

        $relation->newPivotStatement()
            ->where($relation->getRelatedPivotKeyName(), $participant->getKey())
            ->whereIn(
                $relation->getForeignPivotKeyName(),
                (clone $eventQuery)->select($eventQuery->getModel()->getQualifiedKeyName())
            )
            ->update([
                'accepted' => $accept,
                'accept_choice_at' => $now,
                $relation->updatedAt() => $now,
            ]);
    }

    public function cancel(Event $event, ?string $cancellationReason = null): void
    {
        DB::transaction(function () use ($event, $cancellationReason) {
            if ($cancellationReason) {
                $event->cancellation_reason = $cancellationReason;
                $event->save();
            }
            $event->delete();
        });
    }

    /**
     * Cancel events that match with query.
     *
     * Since events models are not loaded (mass update), there are no model events triggered.
     * Soft delete and cancellation reason are set in a single update to keep them consistent.
     *
     * @param  Builder<Event>  $eventQuery
     */
    public function cancelFromQuery(Builder $eventQuery, ?string $cancellationReason = null): void
    {
        $event = $eventQuery->getModel();
        $values = [$event->getDeletedAtColumn() => $event->freshTimestampString()];
        if ($cancellationReason) {
            $values['cancellation_reason'] = $cancellationReason;
        }
        $eventQuery->update($values);
    }
}
