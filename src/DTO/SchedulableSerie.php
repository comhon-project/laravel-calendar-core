<?php

namespace Comhon\Calendar\DTO;

use Comhon\Calendar\Contracts\SchedulableSeriesInterface;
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
            throw new \Exception('$serie is not registered as serie');
        }
        if (! $model instanceof Model) {
            throw new \Exception('$model must be instance of eloquent Model');
        }
        if (! method_exists($model, $this->serie) || ! $model->{$this->serie}() instanceof HasMany) {
            throw new \Exception('$serie must be a HasMany relationship name');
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
