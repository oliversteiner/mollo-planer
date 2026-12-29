<?php

namespace App\Core\Activity;

use LogicException;

/**
 * The kinds of subjects the log knows, each with the fields that may appear. The app registers its own (one instance per
 * application, bound by the app); an entry of an unknown kind is refused.
 */
final class ActivityTypes
{
    /** @var array<string, array<string, ActivityField>> */
    private array $fields = [];

    /** @param  class-string<Recordable>  ...$models */
    public function models(string ...$models): self
    {
        foreach ($models as $model) {
            $this->type($model::activityType(), $model::activityFields());
        }

        return $this;
    }

    /** @param  array<string, ActivityField>  $fields */
    public function type(string $key, array $fields = []): self
    {
        if (isset($this->fields[$key])) {
            throw new LogicException("The activity type [{$key}] is registered twice.");
        }

        if (preg_match('/^[a-z][a-z_]{0,39}$/', $key) !== 1) {
            throw new LogicException("[{$key}] is no key of an activity type.");
        }

        $this->fields[$key] = $fields;

        return $this;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->fields);
    }

    /**
     * @return array<string, ActivityField>
     *
     * @throws LogicException when nobody registered the kind
     */
    public function fieldsOf(string $key): array
    {
        return $this->fields[$key] ?? throw new LogicException("Unknown activity type [{$key}]. Register it in ActivityTypes.");
    }
}
