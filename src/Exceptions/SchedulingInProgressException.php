<?php

namespace Comhon\Calendar\Exceptions;

use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Exceptions\Concerns\DescribesModel;

final class SchedulingInProgressException extends \RuntimeException implements CalendarException
{
    use DescribesModel;

    private function __construct(string $message, public readonly SchedulableInterface $schedulable)
    {
        parent::__construct($message);
    }

    public static function forSchedulable(SchedulableInterface $schedulable): self
    {
        return new self('Schedulable ['.self::describe($schedulable).'] is being scheduled by another process.', $schedulable);
    }
}
