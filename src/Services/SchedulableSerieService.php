<?php

namespace Comhon\Calendar\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Comhon\Calendar\DTO\SchedulableSerie;
use Comhon\Calendar\Enums\EventSelection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class SchedulableSerieService
{
    public function __construct(private EventService $eventService) {}

    /**
     * attach given participants to events attached to given $schedulableSerie (keep unreferenced participants).
     *
     * by default (if $from is null), only events not finished yet (end_at greater than current datetime) are updated.
     *
     * @template TParticipantId of int|string
     *
     * @param  array<TParticipantId>|Collection<int, TParticipantId>  $participantIds
     * @return Collection<int, TParticipantId> participants who have actually been attached.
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

        return $this->eventService->syncParticipantsFromQuery(
            $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection),
            $participantIds,
            $accepted
        );
    }

    /**
     * detach given participants from events attached to given $schedulableSerie.
     *
     * by default (if $from is null), only events not finished yet (end_at greater than current datetime) are updated.
     *
     * @template TParticipantId of int|string
     *
     * @param  array<TParticipantId>|Collection<int, TParticipantId>  $participantIds
     * @return Collection<int, TParticipantId> participants who have actually been detached.
     */
    public function detachParticipants(
        SchedulableSerie $schedulableSerie,
        array|Collection $participantIds,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        EventSelection $selection = EventSelection::Overlapping
    ): Collection {
        $from ??= Carbon::now();

        return $this->eventService->detachParticipantsFromQuery(
            $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection),
            $participantIds
        );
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

        $this->eventService->setParticipationStatusFromQuery(
            $this->eventService->getSchedulableSerieEventsQuery($schedulableSerie, $from, $to, $selection),
            $participant,
            $accept
        );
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
