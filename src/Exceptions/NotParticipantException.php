<?php

namespace Comhon\Calendar\Exceptions;

use Comhon\Calendar\Exceptions\Concerns\DescribesModel;
use Comhon\Calendar\Models\Event;
use Illuminate\Database\Eloquent\Model;

final class NotParticipantException extends \RuntimeException implements CalendarException
{
    use DescribesModel;

    private function __construct(
        string $message,
        public readonly Event $event,
        public readonly Model $participant,
    ) {
        parent::__construct($message);
    }

    public static function forEvent(Event $event, Model $participant): self
    {
        return new self(
            '['.self::describe($participant)."] is not a participant of event [{$event->getKey()}].",
            $event,
            $participant,
        );
    }
}
