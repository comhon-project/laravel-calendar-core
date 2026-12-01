<?php

namespace Tests\Feature\Unit;

use App\Models\Appointment;
use App\Models\BadSchedulable;
use App\Models\BadSchedulableSeries;
use App\Models\User;
use Carbon\Carbon;
use Comhon\Calendar\Exceptions\AlreadyScheduledException;
use Comhon\Calendar\Exceptions\CalendarException;
use Comhon\Calendar\Exceptions\InvalidConfigurationException;
use Comhon\Calendar\Exceptions\InvalidPeriodException;
use Comhon\Calendar\Exceptions\InvalidSchedulableException;
use Comhon\Calendar\Exceptions\InvalidSerieException;
use Comhon\Calendar\Exceptions\MultipleSchedulingsException;
use Comhon\Calendar\Exceptions\NotParticipantException;
use Comhon\Calendar\Exceptions\NotScheduledException;
use Comhon\Calendar\Exceptions\SchedulingInProgressException;
use Comhon\Calendar\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExceptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_period()
    {
        $startAt = Carbon::parse('2026-01-01 10:00:00', 'UTC');
        $endAt = Carbon::parse('2026-01-01 09:00:00', 'UTC');
        $exception = InvalidPeriodException::endNotAfterStart($startAt, $endAt);

        $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
        $this->assertInstanceOf(CalendarException::class, $exception);
        $this->assertSame($startAt, $exception->startAt);
        $this->assertSame($endAt, $exception->endAt);
        $this->assertSame(
            'End date [2026-01-01T09:00:00+00:00] must be after start date [2026-01-01T10:00:00+00:00].',
            $exception->getMessage()
        );
    }

    public function test_invalid_schedulable()
    {
        $schedulable = new BadSchedulable;
        $exception = InvalidSchedulableException::notEloquentModel($schedulable);

        $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
        $this->assertInstanceOf(CalendarException::class, $exception);
        $this->assertSame($schedulable, $exception->schedulable);
        $this->assertSame('Schedulable [App\Models\BadSchedulable] must be an Eloquent model.', $exception->getMessage());
    }

    public function test_invalid_serie()
    {
        $model = new BadSchedulableSeries;

        $exception = InvalidSerieException::notRegistered($model, 'bar');
        $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
        $this->assertInstanceOf(CalendarException::class, $exception);
        $this->assertSame($model, $exception->model);
        $this->assertSame('bar', $exception->serie);
        $this->assertSame('Serie [bar] is not registered in [App\Models\BadSchedulableSeries::series()].', $exception->getMessage());

        $exception = InvalidSerieException::notHasManyRelation($model, 'foo');
        $this->assertSame('foo', $exception->serie);
        $this->assertSame('Serie [foo] of [App\Models\BadSchedulableSeries] must be a HasMany relationship.', $exception->getMessage());
    }

    /**
     * @param  class-string<AlreadyScheduledException|SchedulingInProgressException|NotScheduledException|MultipleSchedulingsException>  $class
     */
    #[DataProvider('providerSchedulingExceptions')]
    public function test_scheduling_exceptions(string $class, string $expectedMessage)
    {
        $schedulable = Appointment::factory()->create();
        $exception = $class::forSchedulable($schedulable);

        $this->assertInstanceOf(\RuntimeException::class, $exception);
        $this->assertInstanceOf(CalendarException::class, $exception);
        $this->assertSame($schedulable, $exception->schedulable);
        $this->assertSame("Schedulable [App\Models\Appointment:{$schedulable->id}] $expectedMessage", $exception->getMessage());
    }

    public static function providerSchedulingExceptions(): array
    {
        return [
            [AlreadyScheduledException::class, 'is already scheduled.'],
            [SchedulingInProgressException::class, 'is being scheduled by another process.'],
            [NotScheduledException::class, 'has no scheduled event.'],
            [MultipleSchedulingsException::class, 'has several scheduled events.'],
        ];
    }

    public function test_scheduling_exception_with_non_persisted_schedulable()
    {
        $exception = NotScheduledException::forSchedulable(new BadSchedulable);

        $this->assertSame('Schedulable [App\Models\BadSchedulable] has no scheduled event.', $exception->getMessage());
    }

    public function test_not_participant()
    {
        $event = Event::factory()->create();
        $participant = User::factory()->create();
        $exception = NotParticipantException::forEvent($event, $participant);

        $this->assertInstanceOf(\RuntimeException::class, $exception);
        $this->assertInstanceOf(CalendarException::class, $exception);
        $this->assertSame($event, $exception->event);
        $this->assertSame($participant, $exception->participant);
        $this->assertSame(
            "[App\Models\User:{$participant->id}] is not a participant of event [{$event->id}].",
            $exception->getMessage()
        );
    }

    public function test_invalid_configuration()
    {
        $exception = InvalidConfigurationException::tableMismatch('calendar-core.participant_model', 'users', 'events');
        $this->assertInstanceOf(\LogicException::class, $exception);
        $this->assertInstanceOf(CalendarException::class, $exception);
        $this->assertSame('calendar-core.participant_model', $exception->configKey);
        $this->assertSame(
            'Config [calendar-core.participant_model] targets table [users] but the authenticated user model uses table [events].',
            $exception->getMessage()
        );

        $exception = InvalidConfigurationException::notHasScheduleModel('calendar-core.creator_model');
        $this->assertSame('calendar-core.creator_model', $exception->configKey);
        $this->assertSame(
            'Config [calendar-core.creator_model] must be an Eloquent model implementing HasScheduleInterface.',
            $exception->getMessage()
        );

        $exception = InvalidConfigurationException::userNotHasSchedule(new Event);
        $this->assertSame('calendar-core.participant_model', $exception->configKey);
        $this->assertSame('User model [Comhon\Calendar\Models\Event] must implement HasScheduleInterface.', $exception->getMessage());
    }
}
