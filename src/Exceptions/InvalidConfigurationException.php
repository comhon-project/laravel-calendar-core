<?php

namespace Comhon\Calendar\Exceptions;

final class InvalidConfigurationException extends \LogicException implements CalendarException
{
    private function __construct(string $message, public readonly string $configKey)
    {
        parent::__construct($message);
    }

    public static function tableMismatch(string $configKey, string $expectedTable, string $actualTable): self
    {
        return new self(
            "Config [$configKey] targets table [$expectedTable] but the authenticated user model uses table [$actualTable].",
            $configKey,
        );
    }

    public static function notHasScheduleModel(string $configKey): self
    {
        return new self("Config [$configKey] must be an Eloquent model implementing HasScheduleInterface.", $configKey);
    }

    public static function userNotHasSchedule(object $user): self
    {
        return new self(
            'User model ['.get_class($user).'] must implement HasScheduleInterface.',
            'calendar-core.participant_model',
        );
    }
}
