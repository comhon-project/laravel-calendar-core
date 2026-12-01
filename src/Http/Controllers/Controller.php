<?php

namespace Comhon\Calendar\Http\Controllers;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class Controller
{
    protected function authorize(string $ability, mixed ...$arguments): Response|bool
    {
        return config('calendar-core.use_policies')
            ? Gate::authorize($ability, ...$arguments)
            : true;
    }
}
