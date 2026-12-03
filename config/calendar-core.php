<?php

use App\Models\User;

// config for Comhon/Calendar
return [

    /*
     | eloquent model to use for participants,
     | it must be instance of HasScheduleInterface
     */
    'participant_model' => User::class,

    /*
     | eloquent model to use for event creators
     */
    'creator_model' => User::class,

    /*
     | all configs related to events API
     | Warning! if you update any api config, don't forget to reset routes cache.
     */
    'api' => [
        /*
         | allow you to use built API routes to manage calendar events.
         | if false, all others api configs are not taken in account.
         */
        'active' => false,

        /*
         | the domain of your api
         */
        'domain' => null,

        /*
         | prefix to apply on all event routes
         */
        'prefix' => null,

        /*
         | middlewares to apply on all event routes
         */
        'middleware' => ['web', 'auth'],

        /*
         | maximum number of participants embedded in each event
         | when the client sends the query parameter `embed_participants`.
         | set to null to embed all participants.
         */
        'embed_participants_limit' => 10,

        /*
         | maximum number of days between `from` and `to` when listing events.
         | null means no limit, setting one is recommended to keep responses bounded.
         */
        'max_period_days' => null,

        /*
         | maximum number of participants whose events are listed in a single request
         | (`participant_ids` of the events listing).
         | null means no limit, setting one is recommended to keep responses bounded.
         */
        'max_listed_participants' => null,
    ],

    /*
     | if you want to define user access using policies, set this config to true.
     | don't forget to publish policies in your project in order to use policies.
     | Warning! without policies, the API performs no access control:
     | any user passing the configured middlewares can access and modify all events.
     */
    'use_policies' => false,
];
