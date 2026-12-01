<?php

namespace Comhon\Calendar\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface ContextAuthorizerInterface
{
    /**
     * Determine whether the authenticated user may use the given context
     * to load and export schedulable models.
     */
    public function authorize(string $context, ?Authenticatable $authUser): bool;
}
