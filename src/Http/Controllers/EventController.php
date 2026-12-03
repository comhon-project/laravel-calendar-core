<?php

namespace Comhon\Calendar\Http\Controllers;

use Carbon\Carbon;
use Closure;
use Comhon\Calendar\Contracts\ContextAuthorizerInterface;
use Comhon\Calendar\Contracts\HasIdentityInterface;
use Comhon\Calendar\Contracts\HasScheduleInterface;
use Comhon\Calendar\Contracts\ParticipantScoperInterface;
use Comhon\Calendar\Exceptions\InvalidConfigurationException;
use Comhon\Calendar\Exceptions\NotParticipantException;
use Comhon\Calendar\Http\Resources\EventResource;
use Comhon\Calendar\Http\Resources\HasScheduleResource;
use Comhon\Calendar\Models\Event;
use Comhon\Calendar\Services\EventService;
use Comhon\MorphedModelExporter\Facades\MorphedModelExporter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $participantClass = $this->verifyIsHasScheduleInterface('calendar-core.participant_model');
        $validated = $request->validate([
            'participant_ids' => $this->getParticipantIdsRules(
                $participantClass,
                true,
                config('calendar-core.api.max_listed_participants')
            ),
            ...$this->getBaseScopeValidation($request),
            'embed_schedulable' => ['boolean'],
            'context' => ['nullable', 'string', 'max:255'],
            'embed_participants' => ['boolean'],
            'embed_canceled' => ['boolean'],
        ]);

        $this->authorize('view-any', [Event::class, $validated['participant_ids']]);
        $context = $this->resolveContext($request, $validated);

        $events = $participantClass::query()
            ->with([
                'events' => fn ($query) => $query->where(fn ($query) => $this->scopeEvents($query, $validated))
                    ->when($request->boolean('embed_canceled'), fn ($query) => $query->withTrashed()),
            ])
            ->findOrFail($validated['participant_ids'], (new $participantClass)->getKeyName())
            ->pluck('events')
            ->flatten();

        if ($request->boolean('embed_schedulable')) {
            MorphedModelExporter::loadMorphedModels($events, 'schedulable', $context);
        }
        if ($request->boolean('embed_participants')) {
            $this->loadParticipants($events);
        }

        return EventResource::collection($events);
    }

    public function listAuthUserEvents(Request $request): AnonymousResourceCollection
    {
        /** @var Model&HasScheduleInterface $authUser */
        $authUser = Auth::user();
        $this->verifySameTable('calendar-core.participant_model', $authUser);

        return $this->listUserEvents($request, $authUser);
    }

    public function listUserEvents(Request $request, Model|int|string $user): AnonymousResourceCollection
    {
        /** @var Model&HasScheduleInterface $user */
        $user = is_object($user) ? $user : app(config('calendar-core.participant_model'))->findOrFail($user);
        $this->verifyUserHasScheduleInterface($user);
        $this->authorize('view-user-events', [Event::class, $user]);

        $validated = $request->validate([
            ...$this->getBaseScopeValidation($request),
            'include_as_creator' => ['boolean'],
            'embed_schedulable' => ['boolean'],
            'context' => ['nullable', 'string', 'max:255'],
            'embed_participants' => ['boolean'],
            'embed_canceled' => ['boolean'],
        ]);
        $context = $this->resolveContext($request, $validated);

        $scopeEvents = fn ($query) => $this->scopeEvents($query, $validated);
        $events = $user->events()
            ->when($request->boolean('embed_canceled'), fn ($query) => $query->withTrashed())
            ->where($scopeEvents)->get();

        $includeAsCreator = $validated['include_as_creator'] ?? false;
        if ($includeAsCreator) {
            $this->verifySameTable('calendar-core.creator_model', $user);
            $creatorButNotParticipant = Event::query()
                ->when($request->boolean('embed_canceled'), fn ($query) => $query->withTrashed())
                ->where('creator_id', $user->getKey())
                ->whereDoesntHave('participants', fn ($query) => $query->where($user->getKeyName(), $user->getKey()))
                ->where($scopeEvents)
                ->get();

            $events = $events->merge($creatorButNotParticipant);
        }

        if ($request->boolean('embed_schedulable')) {
            MorphedModelExporter::loadMorphedModels($events, 'schedulable', $context);
        }
        if ($request->boolean('embed_participants')) {
            $this->loadParticipants($events);
        }

        return EventResource::collection($events);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function getBaseScopeValidation(Request $request): array
    {
        $toRules = ['bail', 'required', 'date', 'after_or_equal:from'];
        $maxDays = config('calendar-core.api.max_period_days');
        if ($maxDays !== null) {
            $toRules[] = function (string $attribute, mixed $value, Closure $fail) use ($request, $maxDays) {
                if (Carbon::parse($request->string('from')->toString())->addDays((int) $maxDays)->lt(Carbon::parse((string) $value))) {
                    $fail(__('the period must not exceed :days days', ['days' => $maxDays]));
                }
            };
        }

        return [
            'from' => ['required', 'date'],
            'to' => $toRules,
            'types' => ['nullable', 'array'],
            'types.*' => ['nullable', 'string'],
        ];
    }

    /**
     * @param  Builder<Event>  $query
     * @param  array<string, mixed>  $inputs  must be already validated
     */
    private function scopeEvents(Builder $query, array $inputs): void
    {
        $hasNullValue = isset($inputs['types']) && in_array(null, $inputs['types']);
        if ($hasNullValue) {
            $inputs['types'] = array_filter($inputs['types'], fn ($value) => $value !== null);
        }

        $query->inPeriod(Carbon::parse($inputs['from']), Carbon::parse($inputs['to']))
            ->where(function ($query) use ($inputs, $hasNullValue) {
                $query->when(
                    isset($inputs['types']),
                    fn ($query) => $query->whereIn('schedulable_type', $inputs['types'])
                )->when(
                    $hasNullValue,
                    fn ($query) => $query->orWhereNull('schedulable_type')
                );
            });
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Event $event): EventResource
    {
        $this->authorize('view', $event);

        $validated = $request->validate([
            'embed_schedulable' => ['boolean'],
            'context' => ['nullable', 'string', 'max:255'],
            'embed_participants' => ['boolean'],
        ]);
        $context = $this->resolveContext($request, $validated);

        $event->load(['creator' => fn ($query) => $query->select($this->getIdentityColumns($query->getModel()))]);
        if ($request->boolean('embed_schedulable')) {
            MorphedModelExporter::loadMorphedModels($event, 'schedulable', $context);
        }
        if ($request->boolean('embed_participants')) {
            $this->loadParticipants($event);
        }

        return new EventResource($event);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, EventService $eventService): EventResource
    {
        /** @var Model $authUser */
        $authUser = Auth::user();
        $this->verifySameTable('calendar-core.creator_model', $authUser);

        $this->authorize('create', Event::class);

        $validated = $this->validateRequest($request);
        $event = DB::transaction(function () use ($validated, $eventService, $authUser) {
            $event = new Event($validated);
            $event->creator()->associate($authUser);
            $event->save();

            /** @var array<int|string> $participantIds */
            $participantIds = $validated['participants']['participant_ids'] ?? [];
            if (count($participantIds)) {
                $eventService->syncParticipants(
                    $event,
                    $participantIds,
                    $validated['participants']['accepted'] ?? false
                );
            }

            return $event;
        });

        return new EventResource($event);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Event $event): EventResource
    {
        $this->authorize('update', $event);

        $validated = $this->validateRequest($request, $event);

        $event->update($validated);

        return new EventResource($event);
    }

    /**
     * Update the specified resource in storage.
     */
    public function reschedule(Request $request, EventService $eventService, Event $event): EventResource
    {
        $this->authorize('update', $event);

        $validated = $request->validate($this->getSchedulePropertiesRules());
        $validated = $this->toUTC($validated);

        $eventService->reschedule($event, $validated['start_at'], $validated['end_at']);

        return new EventResource($event);
    }

    public function getParticipants(Event $event): AnonymousResourceCollection
    {
        $participantClass = $this->verifyIsHasScheduleInterface('calendar-core.participant_model');
        $this->authorize('view', $event);

        $model = new $participantClass;
        $columns = $model->qualifyColumns($this->getIdentityColumns($model));

        return HasScheduleResource::collection($event->participants()->paginate(columns: $columns));
    }

    public function syncParticipants(Request $request, EventService $eventService, Event $event): Response
    {
        $this->authorize('update', $event);

        $participantClass = config('calendar-core.participant_model');
        $validated = $request->validate([
            'accepted' => ['nullable', 'boolean'],
            'participant_ids' => $this->getParticipantIdsRules($participantClass, true),
        ]);

        /** @var array<int|string> $participantIds */
        $participantIds = $validated['participant_ids'];
        $eventService->syncParticipants($event, $participantIds, $validated['accepted'] ?? false);

        return response(null, 204);
    }

    public function detachParticipants(Request $request, EventService $eventService, Event $event): Response
    {
        $this->authorize('update', $event);

        $participantClass = config('calendar-core.participant_model');
        $validated = $request->validate([
            'participant_ids' => $this->getParticipantIdsRules($participantClass, true),
        ]);

        /** @var array<int|string> $participantIds */
        $participantIds = $validated['participant_ids'];
        $eventService->detachParticipants($event, $participantIds);

        return response(null, 204);
    }

    public function accept(Request $request, EventService $eventService, Event $event): Response
    {
        /** @var Model $participant */
        $participant = Auth::user();
        $this->verifySameTable('calendar-core.participant_model', $participant);
        $this->authorize('accept', [$event, $participant]);

        $validated = $request->validate([
            'accept' => ['required', 'boolean'],
        ]);
        try {
            $eventService->setParticipationStatus($event, $participant, $validated['accept']);
        } catch (NotParticipantException $e) {
            throw new AuthorizationException(previous: $e);
        }

        return response(null, 204);
    }

    public function cancel(Request $request, EventService $eventService, Event $event): Response
    {
        $this->authorize('cancel', $event);

        $validated = $request->validate([
            'cancellation_reason' => ['string', 'max:255'],
        ]);

        $eventService->cancel($event, $validated['cancellation_reason'] ?? null);

        return response(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRequest(Request $request, ?Event $event = null): array
    {
        $create = ! $event || ! $event->exists;
        $rules = [
            'name' => ['required', 'string', 'max:255'],
        ];
        if ($create) {
            $participantClass = $this->verifyIsHasScheduleInterface('calendar-core.participant_model');
            $rules = [
                ...$rules,
                ...$this->getSchedulePropertiesRules(),
                'participants.participant_ids' => $this->getParticipantIdsRules($participantClass, false),
                'participants.accepted' => ['nullable', 'boolean'],

            ];
        }

        return $this->toUTC($request->validate($rules));
    }

    /**
     * update the timezone to UTC in case the request contains datetimes in another timezone
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function toUTC(array $validated): array
    {
        $dateTimes = ['start_at', 'end_at'];
        foreach ($dateTimes as $key) {
            if (isset($validated[$key])) {
                $validated[$key] = Carbon::parse($validated[$key])->tz('UTC');
            }
        }

        return $validated;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function getSchedulePropertiesRules(): array
    {
        return [
            'start_at' => ['required', 'date', 'before:end_at'],
            'end_at' => ['required', 'date', 'after:start_at'],
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array<int, mixed>
     */
    private function getParticipantIdsRules(string $modelClass, bool $required = false, ?int $max = null): array
    {
        $key = (new $modelClass)->getKeyName();
        $rules = ['bail', $required ? 'required' : 'nullable', 'array'];
        if ($max !== null) {
            $rules[] = 'max:'.$max;
        }

        return [
            ...$rules,
            function (string $attribute, mixed $value, Closure $fail) {
                foreach ($value as $element) {
                    if (! is_scalar($element)) {
                        $fail(__('each element must be a string or a number'));
                    }
                }
            },
            Rule::exists($modelClass, $key)->when(
                app()->bound(ParticipantScoperInterface::class),
                fn ($query) => app(ParticipantScoperInterface::class)->scope($query, Auth::user())
            ),
        ];
    }

    /**
     * Verify that the authenticated user may use the requested context,
     * then share it with event resources through the request attributes.
     *
     * @param  array<string, mixed>  $inputs  must be already validated
     */
    private function resolveContext(Request $request, array $inputs): ?string
    {
        $context = $inputs['context'] ?? null;
        if ($context === null) {
            return null;
        }
        $authorized = app()->bound(ContextAuthorizerInterface::class)
            && app(ContextAuthorizerInterface::class)->authorize($context, Auth::user());
        if (! $authorized) {
            throw new AuthorizationException(__("unauthorized context ':context'", ['context' => $context]));
        }
        $request->attributes->set(EventResource::CONTEXT, $context);

        return $context;
    }

    /**
     * Load participants count and participants (limited by config to keep the payload bounded) on given events.
     *
     * @param  Collection<int, Event>|Event  $events
     */
    private function loadParticipants(Collection|Event $events): void
    {
        $participantClass = $this->verifyIsHasScheduleInterface('calendar-core.participant_model');

        app(EventService::class)->loadParticipants(
            $events,
            config('calendar-core.api.embed_participants_limit'),
            $this->getIdentityColumns(new $participantClass)
        );
    }

    /**
     * @return string[] key and identity columns (if any) of given model
     */
    private function getIdentityColumns(Model $model): array
    {
        return array_unique([
            $model->getKeyName(),
            ...($model instanceof HasIdentityInterface ? $model->getIdentityColumns() : []),
        ]);
    }

    private function verifySameTable(string $configClassKey, Model $authUser): void
    {
        $expectedTable = app(config($configClassKey))->getTable();
        if ($expectedTable != $authUser->getTable()) {
            throw InvalidConfigurationException::tableMismatch($configClassKey, $expectedTable, $authUser->getTable());
        }
    }

    /**
     * @return class-string<Model&HasScheduleInterface>
     */
    private function verifyIsHasScheduleInterface(string $configClassKey): string
    {
        $configClass = config($configClassKey);
        if (! is_string($configClass) || ! is_subclass_of($configClass, Model::class) || ! is_subclass_of($configClass, HasScheduleInterface::class)) {
            throw InvalidConfigurationException::notHasScheduleModel($configClassKey);
        }

        return $configClass;
    }

    private function verifyUserHasScheduleInterface(object $user): void
    {
        if (! $user instanceof HasScheduleInterface) {
            throw InvalidConfigurationException::userNotHasSchedule($user);
        }
    }
}
