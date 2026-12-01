<?php

namespace Comhon\Calendar\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Enums\EventSelection;
use Comhon\Calendar\Exceptions\AlreadyScheduledException;
use Comhon\Calendar\Exceptions\InvalidPeriodException;
use Comhon\Calendar\Exceptions\InvalidSchedulableException;
use Comhon\Calendar\Exceptions\MultipleSchedulingsException;
use Comhon\Calendar\Exceptions\NotScheduledException;
use Comhon\Calendar\Exceptions\SchedulingInProgressException;
use Comhon\Calendar\Models\Event;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SchedulableService
{
    public function __construct(private EventService $eventService) {}

    /**
     * attach given participants to events attached to given $schedulable (keep unreferenced participants).
     *
     * by default (if $from is null), only events not finished yet (end_at greater than current datetime) are updated.
     *
     * @param  array<int|string>|Collection<int, int|string>  $participantIds
     * @return Collection<int, int|string> participants who have actually been attached.
     */
    public function syncParticipants(
        SchedulableInterface $schedulable,
        array|Collection $participantIds,
        bool $accepted = false,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Collection {
        $from ??= Carbon::now();
        $attached = collect();

        DB::transaction(function () use ($schedulable, $participantIds, $accepted, $from, $to, $selection, &$attached) {
            $eventQuery = $this->eventService->getSchedulableEventsQuery($schedulable, $from, $to, $selection);
            $attached = $this->eventService->syncParticipantsFromQuery($eventQuery, $participantIds, $accepted);
        });

        return $attached;
    }

    /**
     * detach given participants from events attached to given $schedulable.
     *
     * by default (if $from is null), only events not finished yet (end_at greater than current datetime) are updated.
     *
     * @param  array<int|string>|Collection<int, int|string>  $participantIds
     * @return Collection<int, int|string> participants who have actually been detached.
     */
    public function detachParticipants(
        SchedulableInterface $schedulable,
        array|Collection $participantIds,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Collection {
        $from ??= Carbon::now();
        $detached = collect();

        DB::transaction(function () use ($schedulable, $participantIds, $from, $to, $selection, &$detached) {
            $eventQuery = $this->eventService->getSchedulableEventsQuery($schedulable, $from, $to, $selection);
            $detached = $this->eventService->detachParticipantsFromQuery($eventQuery, $participantIds);
        });

        return $detached;
    }

    public function setParticipationStatus(
        SchedulableInterface $schedulable,
        Model $participant,
        bool $accept,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): void {
        $from ??= Carbon::now();

        DB::transaction(function () use ($schedulable, $participant, $accept, $from, $to, $selection) {
            $eventQuery = $this->eventService->getSchedulableEventsQuery($schedulable, $from, $to, $selection);
            $this->eventService->setParticipationStatusFromQuery($eventQuery, $participant, $accept);
        });
    }

    public function schedule(SchedulableInterface $schedulable, CarbonInterface $startAt, CarbonInterface $endAt, Model $creator): Event
    {
        if (! $schedulable instanceof Model) {
            throw InvalidSchedulableException::notEloquentModel($schedulable);
        }
        if ($endAt <= $startAt) {
            throw InvalidPeriodException::endNotAfterStart($startAt, $endAt);
        }

        $lock = Cache::lock("schedule_event_{$schedulable->getKey()}_{$schedulable->getTable()}", 10);
        $event = $lock->get(function () use ($schedulable, $startAt, $endAt, $creator) {
            $query = $this->eventService->getSchedulableEventsQuery($schedulable);
            if ($query->count()) {
                throw AlreadyScheduledException::forSchedulable($schedulable);
            }
            $event = new Event([
                'start_at' => $startAt->copy()->tz('UTC'),
                'end_at' => $endAt->copy()->tz('UTC'),
                'name' => $schedulable->getEventName(),
            ]);
            $event->creator()->associate($creator);
            $event->schedulable()->associate($schedulable);
            $event->save();

            return $event;
        });
        if (! $event) {
            throw SchedulingInProgressException::forSchedulable($schedulable);
        }

        return $event;
    }

    public function reschedule(SchedulableInterface $schedulable, CarbonInterface $startAt, CarbonInterface $endAt): void
    {
        $query = $this->eventService->getSchedulableEventsQuery($schedulable);
        $count = $query->count();
        if ($count == 0) {
            throw NotScheduledException::forSchedulable($schedulable);
        }
        if ($count > 1) {
            throw MultipleSchedulingsException::forSchedulable($schedulable);
        }
        $this->eventService->reschedule($query->firstOrFail(), $startAt, $endAt);
    }

    public function cancelEvents(
        SchedulableInterface $schedulable,
        ?string $cancellationReason = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): void {
        $from ??= Carbon::now();

        $this->eventService->cancelFromQuery(
            $this->eventService->getSchedulableEventsQuery($schedulable, $from, $to, $selection),
            $cancellationReason
        );
    }
}
