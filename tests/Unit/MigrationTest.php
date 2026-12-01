<?php

namespace Tests\Feature\Unit;

use App\Models\UlidAppointment;
use App\Models\UuidUser;
use Carbon\Carbon;
use Comhon\Calendar\Services\EventService;
use Comhon\Calendar\Services\SchedulableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_integer_keys()
    {
        $this->assertSame('integer', Schema::getColumnType('calendar_events', 'creator_id'));
        $this->assertSame('integer', Schema::getColumnType('calendar_events', 'schedulable_id'));
        $this->assertSame('integer', Schema::getColumnType('calendar_event_participants', 'participant_id'));
    }

    public function test_indexes()
    {
        $this->assertHasIndex('calendar_events', ['creator_id']);
        $this->assertHasIndex('calendar_events', ['start_at', 'end_at']);
        $this->assertHasIndex('calendar_events', ['schedulable_type', 'schedulable_id']);
        $this->assertHasIndex('calendar_event_participants', ['event_id', 'participant_id']);
        $this->assertHasIndex('calendar_event_participants', ['participant_id', 'event_id']);
    }

    public function test_uuid_and_ulid_keys()
    {
        try {
            Schema::morphUsingUlids();
            $this->recreateCalendarTables(UuidUser::class);

            $this->assertSame('varchar', Schema::getColumnType('calendar_events', 'creator_id'));
            $this->assertSame('varchar', Schema::getColumnType('calendar_events', 'schedulable_id'));
            $this->assertSame('varchar', Schema::getColumnType('calendar_event_participants', 'participant_id'));

            $creator = UuidUser::create(['name' => 'creator']);
            $participants = collect([UuidUser::create(['name' => 'foo']), UuidUser::create(['name' => 'bar'])]);
            $schedulable = UlidAppointment::create();

            $event = app(SchedulableService::class)->schedule($schedulable, Carbon::now(), Carbon::now()->addHour(), $creator);
            $attached = app(EventService::class)->syncParticipants($event, $participants->pluck('id'));

            $event->refresh();
            $this->assertSame($creator->id, $event->creator_id);
            $this->assertSame($schedulable->id, $event->schedulable_id);
            $this->assertEqualsCanonicalizing($participants->pluck('id')->all(), $attached->all());
            $this->assertTrue($schedulable->event->is($event));
            $this->assertTrue($participants[0]->events()->sole()->is($event));
            $this->assertTrue(
                app(EventService::class)->getParticipantEventsQuery($participants[1], $schedulable)->sole()->is($event)
            );
        } finally {
            Schema::defaultMorphKeyType('int');
        }
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function assertHasIndex(string $table, array $columns): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('columns');

        $this->assertTrue(
            $indexes->contains($columns),
            "no index on [$table] with columns [".implode(', ', $columns).']'
        );
    }

    private function recreateCalendarTables(string $userClass): void
    {
        $migration = include __DIR__.'/../../database/migrations/create_calendar_core_table.php.stub';
        $migration->down();

        config()->set('calendar-core.participant_model', $userClass);
        config()->set('calendar-core.creator_model', $userClass);
        $migration->up();
    }
}
