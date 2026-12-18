<?php

namespace App\Services\Executive;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final readonly class ExecutiveScope
{
    public const TIMEZONE = 'Europe/Madrid';

    public function __construct(
        public ?int $clientId,
        public ?int $warehouseId,
        public CarbonImmutable $from,
        public CarbonImmutable $until,
    ) {}

    public function client(Builder $query, string $column): Builder
    {
        return $query->when($this->clientId !== null, fn (Builder $query) => $query->where($column, $this->clientId));
    }

    public function operation(Builder $query, string $client, string $warehouse): Builder
    {
        return $this->client($query, $client)
            ->when($this->warehouseId !== null, fn (Builder $query) => $query->where($warehouse, $this->warehouseId));
    }

    public function timestamps(Builder $query, string $column): Builder
    {
        return $query->where($column, '>=', $this->from->utc()->toDateTimeString())
            ->where($column, '<', $this->until->utc()->toDateTimeString());
    }

    public function dates(Builder $query, string $column): Builder
    {
        return $query->where($column, '>=', $this->from->toDateString())->where($column, '<', $this->until->toDateString());
    }

    public function previous(): self
    {
        return new self($this->clientId, $this->warehouseId, $this->from->subMonths(count($this->months())), $this->from);
    }

    public function months(): array
    {
        $months = [];
        for ($date = $this->from; $date->lt($this->until); $date = $date->addMonth()) {
            $months[] = $date->format('Y-m');
        }

        return $months;
    }
}
