<?php

namespace App\Services;

use App\Models\User;
use Comhon\Calendar\Contracts\ContextAuthorizerInterface;
use Illuminate\Contracts\Auth\Authenticatable;

class ContextAuthorizerConsumer implements ContextAuthorizerInterface
{
    public function authorize(string $context, ?Authenticatable $authUser): bool
    {
        return $authUser instanceof User && $authUser->has_consumer_ability == true;
    }
}
