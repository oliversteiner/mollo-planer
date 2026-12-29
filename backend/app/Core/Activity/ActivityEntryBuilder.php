<?php

namespace App\Core\Activity;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The activity log is append-only: an entry is neither changed nor deleted through its model. Freeing space is a step of
 * its own (docs/protokoll.md §10).
 *
 * @extends Builder<ActivityEntry>
 */
final class ActivityEntryBuilder extends Builder
{
    public function update(array $values): never
    {
        $this->refuse();
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        $this->refuse();
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        $this->refuse();
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        $this->refuse();
    }

    public function incrementEach(array $columns, array $extra = []): never
    {
        $this->refuse();
    }

    public function decrementEach(array $columns, array $extra = []): never
    {
        $this->refuse();
    }

    public function touch($column = null): never
    {
        $this->refuse();
    }

    public function truncate(): never
    {
        $this->refuse();
    }

    public function delete(): never
    {
        $this->refuse();
    }

    public function forceDelete(): never
    {
        $this->refuse();
    }

    private function refuse(): never
    {
        throw new LogicException('The activity log is append-only.');
    }
}
