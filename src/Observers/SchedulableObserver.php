<?php

namespace Comhon\Calendar\Observers;

use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Contracts\SchedulableSeriesInterface;
use Comhon\Calendar\DTO\SchedulableSerie;
use Comhon\Calendar\Models\Event;
use Comhon\Calendar\Services\SchedulableSerieService;
use Comhon\Calendar\Services\SchedulableService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SchedulableObserver
{
    public function __construct(
        private SchedulableService $schedulableService,
        private SchedulableSerieService $schedulableSerieService,
    ) {}

    public function deleting(SchedulableInterface|SchedulableSeriesInterface $schedulable): void
    {
        if ($this->isHardDeleting($schedulable)) {
            $this->deleteAllEvents($schedulable);
        } else {
            $this->cancelUpcomingEvents($schedulable);
        }
    }

    private function isHardDeleting(SchedulableInterface|SchedulableSeriesInterface $schedulable): bool
    {
        return ! method_exists($schedulable, 'isForceDeleting') || $schedulable->isForceDeleting();
    }

    private function cancelUpcomingEvents(SchedulableInterface|SchedulableSeriesInterface $schedulable): void
    {
        if ($schedulable instanceof SchedulableInterface) {
            $this->schedulableService->cancelEvents($schedulable);
        }
        if ($schedulable instanceof SchedulableSeriesInterface) {
            foreach ($schedulable->series() as $serie) {
                $this->schedulableSerieService->cancelEvents(new SchedulableSerie($schedulable, $serie));
            }
        }
    }

    /**
     * Hard deletes all events (past, upcoming and already cancelled), soft-deleted schedulables included.
     */
    private function deleteAllEvents(SchedulableInterface|SchedulableSeriesInterface $schedulable): void
    {
        if ($schedulable instanceof SchedulableInterface) {
            /** @var SchedulableInterface&Model $schedulable */
            Event::withTrashed()
                ->where('schedulable_type', $schedulable->getMorphClass())
                ->where('schedulable_id', $schedulable->getKey())
                ->forceDelete();
        }
        if ($schedulable instanceof SchedulableSeriesInterface) {
            foreach ($schedulable->series() as $serie) {
                $relation = (new SchedulableSerie($schedulable, $serie))->getSerieRelation();
                $related = $relation->getRelated();

                Event::withTrashed()
                    ->where('schedulable_type', $related->getMorphClass())
                    ->whereIn(
                        'schedulable_id',
                        $relation->withoutGlobalScope(SoftDeletingScope::class)->select($related->getQualifiedKeyName())
                    )
                    ->forceDelete();
            }
        }
    }
}
