<?php

namespace Comhon\Calendar\Exceptions\Concerns;

use Illuminate\Database\Eloquent\Model;

trait DescribesModel
{
    protected static function describe(object $model): string
    {
        return $model instanceof Model && $model->getKey() !== null
            ? get_class($model).':'.$model->getKey()
            : get_class($model);
    }
}
