<?php

namespace Comhon\Calendar\DTO;

use Comhon\Calendar\Contracts\SchedulableSeriesInterface;
use Comhon\Calendar\Exceptions\InvalidSchedulableException;
use Comhon\Calendar\Exceptions\InvalidSerieException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchedulableSerie
{
    /**
     * @var SchedulableSeriesInterface&Model
     */
    private SchedulableSeriesInterface $model;

    /**
     * @param  string  $serie  a HasMany relationship name callable from $model
     */
    public function __construct(SchedulableSeriesInterface $model, private string $serie)
    {
        if (! in_array($serie, $model->series())) {
            throw InvalidSerieException::notRegistered($model, $serie);
        }
        if (! $model instanceof Model) {
            throw InvalidSchedulableException::notEloquentModel($model);
        }
        if (! method_exists($model, $this->serie) || ! $model->{$this->serie}() instanceof HasMany) {
            throw InvalidSerieException::notHasManyRelation($model, $serie);
        }
        $this->model = $model;
    }

    /**
     * @return SchedulableSeriesInterface&Model
     */
    public function getModel(): SchedulableSeriesInterface
    {
        return $this->model;
    }

    public function getSerie(): string
    {
        return $this->serie;
    }

    /**
     * @return HasMany<Model, Model>
     */
    public function getSerieRelation(): HasMany
    {
        return $this->model->{$this->serie}();
    }
}
