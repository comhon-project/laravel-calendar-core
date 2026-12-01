<?php

namespace Comhon\Calendar\Exceptions;

use Carbon\CarbonInterface;

final class InvalidPeriodException extends \InvalidArgumentException implements CalendarException
{
    private function __construct(
        string $message,
        public readonly CarbonInterface $startAt,
        public readonly CarbonInterface $endAt,
    ) {
        parent::__construct($message);
    }

    public static function endNotAfterStart(CarbonInterface $startAt, CarbonInterface $endAt): self
    {
        return new self(
            "End date [{$endAt->toIso8601String()}] must be after start date [{$startAt->toIso8601String()}].",
            $startAt,
            $endAt,
        );
    }
}
