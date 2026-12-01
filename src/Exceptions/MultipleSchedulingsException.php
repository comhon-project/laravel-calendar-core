<?php

namespace Comhon\Calendar\Exceptions;

use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\Exceptions\Concerns\DescribesModel;

final class MultipleSchedulingsException extends \RuntimeException implements CalendarException
{
    use DescribesModel;

    private function __construct(string $message, public readonly SchedulableInterface $schedulable)
    {
        parent::__construct($message);
    }

    public static function forSchedulable(SchedulableInterface $schedulable): self
    {
        return new self('Schedulable ['.self::describe($schedulable).'] has several scheduled events.', $schedulable);
    }
}
