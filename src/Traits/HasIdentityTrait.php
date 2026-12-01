<?php

namespace Comhon\Calendar\Traits;

trait HasIdentityTrait
{
    /**
     * @return array<string, mixed>
     */
    public function getIdentity(): array
    {
        return $this->only($this->getIdentityColumns());
    }
}
