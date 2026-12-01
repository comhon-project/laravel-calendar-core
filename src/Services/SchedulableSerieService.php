<?php

namespace Comhon\Calendar\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Comhon\Calendar\DTO\SchedulableSerie;
use Comhon\Calendar\Enums\EventSelection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SchedulableSerieService
{
    public function __construct(private EventService $eventService) {}

    /**
     * attach given participants to events attached to given $schedulableSerie (keep unreferenced participants).
     *
     * by default (if $from is null), only events not finished yet (end_at greater than current datetime) are updated.
     *
     * @param  array<int|string>|Collection<int, int|string>  $participantIds
     * @return Collection<int, int|string> participants who have actually been attached.
     */
    public function syncParticipants(
        SchedulableSerie $schedulableSerie,
        array|Collection $participantIds,
        bool $accepted = false,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Collection {
        $from ??= Carbon::now();
        $attached = collect();

        DB::transaction(function () use ($schedulableSerie, $participantIds, $accepted, $from, $to, $selection, &$attached) {
            $eventQuery = $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection);
            $attached = $this->eventService->syncParticipantsFromQuery($eventQuery, $participantIds, $accepted);
        });

        return $attached;
    }

    /**
     * detach given participants from events attached to given $schedulableSerie.
     *
     * by default (if $from is null), only events not finished yet (end_at greater than current datetime) are updated.
     *
     * @param  array<int|string>|Collection<int, int|string>  $participantIds
     * @return Collection<int, int|string> participants who have actually been detached.
     */
    public function detachParticipants(
        SchedulableSerie $schedulableSerie,
        array|Collection $participantIds,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Collection {
        $from ??= Carbon::now();
        $detached = collect();

        DB::transaction(function () use ($schedulableSerie, $participantIds, $from, $to, $selection, &$detached) {
            $eventQuery = $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection);
            $detached = $this->eventService->detachParticipantsFromQuery($eventQuery, $participantIds);
        });

        return $detached;
    }

    public function setParticipationStatus(
        SchedulableSerie $schedulableSerie,
        Model $participant,
        bool $accept,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): void {
        $from ??= Carbon::now();

        DB::transaction(function () use ($schedulableSerie, $participant, $accept, $from, $to, $selection) {
            $eventQuery = $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection);
            $this->eventService->setParticipationStatusFromQuery($eventQuery, $participant, $accept);
        });
    }

    public function cancelEvents(
        SchedulableSerie $schedulableSerie,
        ?string $cancellationReason = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): void {
        $from ??= Carbon::now();

        $this->eventService->cancelFromQuery(
            $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection),
            $cancellationReason
        );
    }
}
