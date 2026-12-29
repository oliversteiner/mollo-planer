<?php

namespace App\Core\Activity;

/**
 * A model whose changes go into the activity log. The app implements it, observes the model with ActivityObserver and
 * registers it in ActivityTypes; the base names no model of the app.
 */
interface Recordable
{
    /** The fixed key of the kind ("task"), not a class or table name. */
    public static function activityType(): string;

    /**
     * The fields that may appear in the log. Everything else stays out.
     *
     * @return array<string, ActivityField>
     */
    public static function activityFields(): array;

    /** The title at this moment, readable after the element is gone. Null for people: the name is looked up when reading. */
    public function activityLabel(): ?string;

    /** The project the entry belongs to; null for the administration. */
    public function activityProjectId(): ?int;
}
