<?php

namespace Comhon\Calendar\Exceptions;

use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Contracts\SchedulableSeriesInterface;

final class InvalidSchedulableException extends \InvalidArgumentException implements CalendarException
{
    private function __construct(
        string $message,
        public readonly SchedulableInterface|SchedulableSeriesInterface $schedulable,
    ) {
        parent::__construct($message);
    }

    public static function notEloquentModel(SchedulableInterface|SchedulableSeriesInterface $schedulable): self
    {
        return new self('Schedulable ['.get_class($schedulable).'] must be an Eloquent model.', $schedulable);
    }
}
