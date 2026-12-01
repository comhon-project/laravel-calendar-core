<?php

namespace Comhon\Calendar\Exceptions;

use Comhon\Calendar\Contracts\SchedulableSeriesInterface;

final class InvalidSerieException extends \InvalidArgumentException implements CalendarException
{
    private function __construct(
        string $message,
        public readonly SchedulableSeriesInterface $model,
        public readonly string $serie,
    ) {
        parent::__construct($message);
    }

    public static function notRegistered(SchedulableSeriesInterface $model, string $serie): self
    {
        return new self("Serie [$serie] is not registered in [".get_class($model).'::series()].', $model, $serie);
    }

    public static function notHasManyRelation(SchedulableSeriesInterface $model, string $serie): self
    {
        return new self("Serie [$serie] of [".get_class($model).'] must be a HasMany relationship.', $model, $serie);
    }
}
