<?php

namespace Tests\Feature\Services;

use App\Models\BadSchedulable;
use App\Models\StringKeyUser;
use App\Models\TrainingProgram;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\Carbon;
use Comhon\Calendar\Contracts\SchedulableInterface;
use Comhon\Calendar\DTO\SchedulableSerie;
use Comhon\Calendar\Enums\EventSelection;
use Comhon\Calendar\Events\EventRescheduled;
use Comhon\Calendar\Events\ParticipantsAttached;
use Comhon\Calendar\Events\ParticipantsDetached;
use Comhon\Calendar\Events\ParticipationStatusSet;
use Comhon\Calendar\Exceptions\InvalidPeriodException;
use Comhon\Calendar\Exceptions\InvalidSchedulableException;
use Comhon\Calendar\Exceptions\NotParticipantException;
use Comhon\Calendar\Models\Event;
use Comhon\Calendar\Services\EventService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as LaravelEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_schedulable_events_query_success()
    {
        /** @var SchedulableInterface $schedulable */
        $schedulable = TrainingSession::factory()->create();

        $query = app(EventService::class)->getSchedulableEventsQuery($schedulable);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" = ? and "training_sessions"."deleted_at" is null))) and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $this->assertEquals(
            ['session', $schedulable->id],
            $query->getBindings(),
        );
    }

    public function test_get_schedulable_events_query_with_dates()
    {
        /** @var SchedulableInterface $schedulable */
        $schedulable = TrainingSession::factory()->create();
        $from = Carbon::now()->setMicro(0);
        $to = Carbon::now()->addHour()->setMicro(0);

        $query = app(EventService::class)->getSchedulableEventsQuery($schedulable, $from, $to);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" = ? and "training_sessions"."deleted_at" is null))) and "end_at" > ? and "start_at" < ? and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $bindings = $query->getBindings();
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $to);
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $from);
    }

    public function test_get_schedulable_events_query_failure()
    {
        $this->expectException(InvalidSchedulableException::class);
        $this->expectExceptionMessage('must be an Eloquent model');
        app(EventService::class)->getSchedulableEventsQuery(new BadSchedulable);
    }

    public function test_get_schedulable_serie_events_query_success()
    {
        /** @var TrainingProgram $training */
        $training = TrainingProgram::factory()->create();

        $query = app(EventService::class)->getSchedulableSerieEventsQuery(new SchedulableSerie($training, 'sessions'));
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" in (select "id" from "training_sessions" where "training_sessions"."training_program_id" = ? and "training_sessions"."training_program_id" is not null and "training_sessions"."deleted_at" is null) and "training_sessions"."deleted_at" is null))) and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $this->assertEquals(
            ['session', $training->id],
            $query->getBindings(),
        );
    }

    public function test_get_schedulable_serie_events_query_with_dates()
    {
        /** @var TrainingProgram $training */
        $training = TrainingProgram::factory()->create();
        $from = Carbon::now()->setMicro(0);
        $to = Carbon::now()->addHour()->setMicro(0);

        $query = app(EventService::class)->getSchedulableSerieEventsQuery(new SchedulableSerie($training, 'sessions'), $from, $to);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" in (select "id" from "training_sessions" where "training_sessions"."training_program_id" = ? and "training_sessions"."training_program_id" is not null and "training_sessions"."deleted_at" is null) and "training_sessions"."deleted_at" is null))) and "end_at" > ? and "start_at" < ? and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $bindings = $query->getBindings();
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $to);
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $from);
    }

    public function test_get_participant_events_query_schedulable_success()
    {
        /** @var SchedulableInterface $schedulable */
        $schedulable = TrainingSession::factory()->create();
        $user = User::factory()->create();

        $query = app(EventService::class)->getParticipantEventsQuery($user, $schedulable);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" = ? and "training_sessions"."deleted_at" is null))) and exists (select * from "users" inner join "calendar_event_participants" on "users"."id" = "calendar_event_participants"."participant_id" where "calendar_events"."id" = "calendar_event_participants"."event_id" and "id" = ? and "users"."deleted_at" is null) and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $this->assertEquals(
            ['session', $schedulable->id, $user->id],
            $query->getBindings(),
        );
    }

    public function test_get_participant_events_query_schedulable_serie_success()
    {
        /** @var TrainingProgram $training */
        $training = TrainingProgram::factory()->create();
        $schedulableSerie = new SchedulableSerie($training, 'sessions');
        $user = User::factory()->create();

        $query = app(EventService::class)->getParticipantEventsQuery($user, $schedulableSerie);
        $this->assertEquals(
            'session',
            $query->getBindings()[0],
        );
    }

    public function test_get_participant_events_query_with_dates()
    {
        /** @var SchedulableInterface $schedulable */
        $schedulable = TrainingSession::factory()->create();
        $from = Carbon::now()->setMicro(0);
        $to = Carbon::now()->addHour()->setMicro(0);
        $syncFrom = Carbon::now()->addHour()->setMicro(0);
        $user = User::factory()->create();

        $query = app(EventService::class)->getParticipantEventsQuery($user, $schedulable, $from, $to, $syncFrom);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" = ? and "training_sessions"."deleted_at" is null))) and "end_at" > ? and "start_at" < ? and exists (select * from "users" inner join "calendar_event_participants" on "users"."id" = "calendar_event_participants"."participant_id" where "calendar_events"."id" = "calendar_event_participants"."event_id" and "id" = ? and "calendar_event_participants"."created_at" >= ? and "users"."deleted_at" is null) and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $bindings = $query->getBindings();
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $syncFrom);
        $userId = array_pop($bindings);
        $this->assertTrue($userId == $user->id);
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $to);
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $from);
    }

    public function test_get_participant_events_query_with_sync_from_success()
    {
        /** @var TrainingProgram $training */
        $training = TrainingProgram::factory()
            ->has(TrainingSession::factory(2)->has(Event::factory(), 'event'), 'sessions')
            ->create();
        [$oldEvent, $newEvent] = $training->sessions->pluck('event')->all();
        $user = User::factory()->create();

        $user->events()->attach($oldEvent->id);
        Carbon::setTestNow(Carbon::now()->addHour());
        $syncFrom = Carbon::now();
        $user->events()->attach($newEvent->id);

        $events = app(EventService::class)
            ->getParticipantEventsQuery($user, new SchedulableSerie($training, 'sessions'), syncFrom: $syncFrom)
            ->get();

        $this->assertEquals([$newEvent->id], $events->pluck('id')->all());
    }

    public function test_participant_attached_twice_failure()
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();
        $event->participants()->attach($user->id);

        $this->expectException(UniqueConstraintViolationException::class);
        $event->participants()->attach($user->id);
    }

    public function test_load_participants_success()
    {
        $events = Event::factory(2)->create();
        $participants = User::factory(3)->create();
        $events[0]->participants()->attach($participants->pluck('id'));
        $events[1]->participants()->attach($participants[2]->id);

        DB::enableQueryLog();
        app(EventService::class)->loadParticipants($events, 2, ['id', 'name']);
        $this->assertCount(2, DB::getQueryLog());

        $this->assertEquals(3, $events[0]->participants_count);
        $this->assertEquals(1, $events[1]->participants_count);
        $this->assertEquals(
            [$participants[0]->id, $participants[1]->id],
            $events[0]->participants->pluck('id')->all()
        );
        $this->assertEquals([$participants[2]->id], $events[1]->participants->pluck('id')->all());

        $first = $events[0]->participants->first();
        $this->assertEquals(['id', 'name'], array_keys($first->getAttributes()));
        $this->assertEquals($events[0]->id, $first->pivot->event_id);
        $this->assertEquals($participants[0]->id, $first->pivot->participant_id);
    }

    public function test_load_participants_ordered_by_attachment_date()
    {
        $event = Event::factory()->create();
        $participants = User::factory(3)->create();
        $event->participants()->attach($participants[2]->id);
        Carbon::setTestNow(Carbon::now()->addMinute());
        $event->participants()->attach([$participants[0]->id, $participants[1]->id]);

        app(EventService::class)->loadParticipants($event);

        $this->assertEquals(
            [$participants[2]->id, $participants[0]->id, $participants[1]->id],
            $event->participants->pluck('id')->all()
        );
    }

    public function test_load_participants_single_event_success()
    {
        $event = Event::factory()->create();
        $event->participants()->attach(User::factory(3)->create()->pluck('id'));

        app(EventService::class)->loadParticipants($event, 5);

        $this->assertEquals(3, $event->participants_count);
        $this->assertCount(3, $event->participants);
    }

    public function test_load_participants_without_limit_success()
    {
        $event = Event::factory()->create();
        $event->participants()->attach(User::factory(3)->create()->pluck('id'));

        app(EventService::class)->loadParticipants($event);

        $this->assertEquals(3, $event->participants_count);
        $this->assertCount(3, $event->participants);
    }

    public function test_load_participants_empty_collection()
    {
        DB::enableQueryLog();
        app(EventService::class)->loadParticipants(new Collection, 5);

        $this->assertEmpty(DB::getQueryLog());
    }

    public function test_reschedule_event_success()
    {
        $event = Event::factory()->create();

        $newStart = Carbon::now()->addDay()->setMicro(0);
        $newEnd = Carbon::now()->addDay()->addHours(5)->setMicro(0);

        LaravelEvent::fake();
        app(EventService::class)->reschedule($event, $newStart, $newEnd);
        LaravelEvent::assertDispatched(EventRescheduled::class);

        $event->refresh();
        $this->assertEquals($newStart, $event->start_at);
        $this->assertEquals($newEnd, $event->end_at);
    }

    public function test_reschedule_event_invalid_dates()
    {
        $event = Event::factory()->create();

        $newStart = Carbon::now()->addDay()->addHours(5)->setMicro(0);
        $newEnd = Carbon::now()->addDay()->setMicro(0);

        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('must be after start date');
        app(EventService::class)->reschedule($event, $newStart, $newEnd);
    }

    public function test_reschedule_finished_event_success()
    {
        $event = Event::factory([
            'start_at' => Carbon::now()->subDays(2),
            'end_at' => Carbon::now()->subDay(),
        ])->create();

        $newStart = Carbon::now()->addDay()->setMicro(0);
        $newEnd = Carbon::now()->addDay()->addHours(5)->setMicro(0);

        LaravelEvent::fake();
        app(EventService::class)->reschedule($event, $newStart, $newEnd);
        LaravelEvent::assertDispatched(EventRescheduled::class);

        $event->refresh();
        $this->assertEquals($newStart, $event->start_at);
        $this->assertEquals($newEnd, $event->end_at);
    }

    #[DataProvider('providerBoolean')]
    public function test_set_participation_status_event_success($accepted)
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();
        $user->events()->attach($event);

        LaravelEvent::fake();
        app(EventService::class)->setParticipationStatus($event, $user, $accepted);
        LaravelEvent::assertDispatched(ParticipationStatusSet::class);

        $event->refresh();
        $this->assertEquals($accepted, $event->participants->first()->pivot->accepted);
        $this->assertNotNull($event->participants->first()->pivot->accept_choice_at);
    }

    public function test_set_participation_status_event_failure()
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();

        $this->expectException(NotParticipantException::class);
        $this->expectExceptionMessage('is not a participant of event');
        app(EventService::class)->setParticipationStatus($event, $user, true);
    }

    public function test_set_participation_status_from_query()
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::now()->subDay());
        $user->events()->attach($event);
        Carbon::setTestNow();

        $query = Event::query()->whereKey($event->id);
        app(EventService::class)->setParticipationStatusFromQuery($query, $user, true);

        $pivot = $event->participants()->first()->pivot;
        $this->assertTrue($pivot->accepted);
        $this->assertEquals($pivot->accept_choice_at, $pivot->updated_at);
        $this->assertTrue($pivot->updated_at->gt($pivot->created_at));
        $this->assertNull($query->getQuery()->columns, 'given query must not be modified');
    }

    public function test_set_participation_status_never_attaches_participant()
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();

        LaravelEvent::fake();
        try {
            app(EventService::class)->setParticipationStatus($event, $user, true);
            $this->fail('NotParticipantException expected');
        } catch (NotParticipantException) {
        }

        $this->assertFalse($event->participants()->exists());
        LaravelEvent::assertNotDispatched(ParticipationStatusSet::class);
    }

    public function test_cancel_event_success()
    {
        $event = Event::factory()->create();

        app(EventService::class)->cancel($event);

        $this->assertNull(Event::find($event->id));
        $this->assertNotNull(Event::withTrashed()->find($event->id));
    }

    #[DataProvider('providerBoolean')]
    public function test_sync_praticipants_to_event_success($accepted)
    {
        $event = Event::factory()->create();
        $users = User::factory(2)->create();

        LaravelEvent::fake();
        $attached = app(EventService::class)->syncParticipants($event, $users->pluck('id'), $accepted);
        LaravelEvent::assertDispatched(
            ParticipantsAttached::class,
            fn (ParticipantsAttached $e) => $e->attached->pluck('id')->sort()->values()->all() == $users->pluck('id')->sort()->values()->all()
        );

        $this->assertEquals($users->pluck('id')->all(), $attached->all());

        $participants = $event->refresh()->participants;
        $this->assertCount(2, $participants);
        foreach ($participants as $participant) {
            if ($accepted) {
                $this->assertTrue($participant->pivot->accepted);
                $this->assertNotNull($participant->pivot->accept_choice_at);
            } else {
                $this->assertNull($participant->pivot->accepted);
                $this->assertNull($participant->pivot->accept_choice_at);
            }
        }
    }

    #[DataProvider('providerBoolean')]
    public function test_sync_praticipants_to_event_with_already_attached_success($accepted)
    {
        $event = Event::factory()->create();
        $users = User::factory(2)->create();
        $users[0]->events()->attach([$event->id => ['accepted' => false]]);

        LaravelEvent::fake();
        $attached = app(EventService::class)->syncParticipants($event, $users->pluck('id'), $accepted);
        LaravelEvent::assertDispatched(
            ParticipantsAttached::class,
            fn (ParticipantsAttached $e) => $e->attached->pluck('id')->all() == [$users[1]->id]
        );

        $this->assertEquals([$users[1]->id], $attached->all());

        $participants = $event->refresh()->participants()->orderBy('id')->get();
        $this->assertCount(2, $participants);
        $this->assertFalse($participants[0]->pivot->accepted); // must stay unchanged
        if ($accepted) {
            $this->assertTrue($participants[1]->pivot->accepted);
        } else {
            $this->assertNull($participants[1]->pivot->accepted);
        }
    }

    public function test_sync_praticipants_to_event_with_no_attachement_success()
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();
        $user->events()->attach([$event->id => ['accepted' => false]]);

        LaravelEvent::fake();
        $attached = app(EventService::class)->syncParticipants($event, [$user->id]);
        LaravelEvent::assertNotDispatched(ParticipantsAttached::class);

        $this->assertEmpty($attached->all());

        $participants = $event->refresh()->participants()->orderBy('id')->get();
        $this->assertCount(1, $participants);
        $this->assertFalse($participants[0]->pivot->accepted); // must stay unchanged

    }

    public function test_detach_praticipants_from_event_success()
    {
        $event = Event::factory()->create();
        $users = User::factory(2)
            ->hasAttached($event, [], 'events')
            ->create();

        LaravelEvent::fake();
        $detached = app(EventService::class)->detachParticipants($event, $users->pluck('id'));
        LaravelEvent::assertDispatched(
            ParticipantsDetached::class,
            fn (ParticipantsDetached $e) => $e->detached->pluck('id')->sort()->values()->all() == $users->pluck('id')->sort()->values()->all()
        );

        $this->assertEquals($users->pluck('id')->all(), $detached->all());
        $this->assertCount(0, $event->refresh()->participants);
    }

    public function test_detach_praticipants_from_event_with_already_attached_success()
    {
        $event = Event::factory()->create();
        $users = User::factory(2)->create();
        $users[0]->events()->attach([$event->id => ['accepted' => false]]);

        LaravelEvent::fake();
        $detached = app(EventService::class)->detachParticipants($event, $users->pluck('id'));
        LaravelEvent::assertDispatched(
            ParticipantsDetached::class,
            fn (ParticipantsDetached $e) => $e->detached->pluck('id')->all() == [$users[0]->id]
        );

        $this->assertEquals([$users[0]->id], $detached->all());
        $this->assertCount(0, $event->refresh()->participants);
    }

    public function test_detach_praticipants_from_event_with_no_attachement_success()
    {
        $event = Event::factory()->create();
        $users = User::factory(2)->create();

        LaravelEvent::fake();
        $detached = app(EventService::class)->detachParticipants($event, $users->pluck('id'));
        LaravelEvent::assertNotDispatched(ParticipantsDetached::class);

        $this->assertEmpty($detached->all());
        $this->assertCount(0, $event->refresh()->participants);
    }

    public function test_sync_and_detach_participants_from_query_keep_id_types()
    {
        $events = Event::factory(2)->create();
        $ids = User::factory(2)->create()->pluck('id')->map(fn ($id) => (string) $id);
        $query = Event::whereKey($events->pluck('id'));

        $attached = app(EventService::class)->syncParticipantsFromQuery($query, $ids);
        $this->assertSame($ids->all(), $attached->all());

        $detached = app(EventService::class)->detachParticipantsFromQuery($query, $ids);
        $this->assertSame($ids->all(), $detached->all());
    }

    public function test_sync_and_detach_participants_from_query_keep_distinct_string_keys()
    {
        $this->recreateCalendarTables(StringKeyUser::class);

        $creator = StringKeyUser::create(['id' => 'creator', 'name' => 'creator']);
        $ids = ['05', '5'];
        foreach ($ids as $id) {
            StringKeyUser::create(['id' => $id, 'name' => $id]);
        }
        $eventIds = collect([1, 2])->map(function () use ($creator) {
            $event = new Event(['name' => 'event', 'start_at' => Carbon::now(), 'end_at' => Carbon::now()->addHour()]);
            $event->creator()->associate($creator);
            $event->save();

            return $event->id;
        });
        $query = Event::whereKey($eventIds);

        $this->assertSame($ids, app(EventService::class)->syncParticipantsFromQuery($query, $ids)->all());
        $this->assertSame($ids, app(EventService::class)->detachParticipantsFromQuery($query, $ids)->all());
    }

    #[DataProvider('providerSelectionOperator')]
    public function test_get_schedulable_events_query_with_selection(EventSelection $selection, string $operator)
    {
        /** @var SchedulableInterface $schedulable */
        $schedulable = TrainingSession::factory()->create();
        $from = Carbon::now()->setMicro(0);
        $to = Carbon::now()->addHour()->setMicro(0);

        $query = app(EventService::class)->getSchedulableEventsQuery($schedulable, $from, $to, $selection);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" = ? and "training_sessions"."deleted_at" is null))) and "start_at" '.$operator.' ? and "start_at" < ? and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $bindings = $query->getBindings();
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $to);
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $from);
    }

    #[DataProvider('providerSelectionOperator')]
    public function test_get_schedulable_serie_events_query_with_selection(EventSelection $selection, string $operator)
    {
        /** @var TrainingProgram $training */
        $training = TrainingProgram::factory()->create();
        $from = Carbon::now()->setMicro(0);
        $to = Carbon::now()->addHour()->setMicro(0);

        $query = app(EventService::class)
            ->getSchedulableSerieEventsQuery(new SchedulableSerie($training, 'sessions'), $from, $to, $selection);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" in (select "id" from "training_sessions" where "training_sessions"."training_program_id" = ? and "training_sessions"."training_program_id" is not null and "training_sessions"."deleted_at" is null) and "training_sessions"."deleted_at" is null))) and "start_at" '.$operator.' ? and "start_at" < ? and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
        $bindings = $query->getBindings();
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $to);
        $dateTime = array_pop($bindings);
        $this->assertTrue($dateTime == $from);
    }

    #[DataProvider('providerNotStartedSelection')]
    public function test_get_schedulable_events_query_with_selection_without_from(EventSelection $selection)
    {
        /** @var SchedulableInterface $schedulable */
        $schedulable = TrainingSession::factory()->create();

        $query = app(EventService::class)->getSchedulableEventsQuery($schedulable, selection: $selection);
        $this->assertEquals(
            'select * from "calendar_events" where (("calendar_events"."schedulable_type" = ? and exists (select * from "training_sessions" where "calendar_events"."schedulable_id" = "training_sessions"."id" and "id" = ? and "training_sessions"."deleted_at" is null))) and "calendar_events"."deleted_at" is null',
            $query->toSql(),
        );
    }

    public static function providerSelectionOperator()
    {
        return [
            [EventSelection::StartingFrom, '>='],
            [EventSelection::StartingAfter, '>'],
        ];
    }

    public static function providerNotStartedSelection()
    {
        return [
            [EventSelection::StartingFrom],
            [EventSelection::StartingAfter],
        ];
    }
}
