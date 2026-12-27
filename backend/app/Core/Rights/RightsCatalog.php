<?php

namespace App\Core\Rights;

use InvalidArgumentException;

/**
 * Every right there is: those of the base (CoreRight) and those the app registers (Auftrag 125, K2b). The app binds
 * one catalog in its service provider; App\Support\Rights reads it. The order is the one of the settings page.
 *
 * The base also needs to know four rights of the app by what they mean, not by name: seeing every area, managing
 * every area, deleting an area (who may delete it keeps it alive), and creating one (who may choose its members).
 */
final readonly class RightsCatalog
{
    /** @var array<string, RegisteredRight> by value, in order */
    private array $rights;

    /**
     * @param  list<RegisteredRight>  $appRights  all rights of the app, in order
     * @param  RegisteredRight  $viewAllAreas  see every area, even without membership (system)
     * @param  RegisteredRight  $manageAllAreas  every right in every area, whatever the membership (system)
     * @param  RegisteredRight  $deleteArea  delete the area (a right in the area)
     * @param  RegisteredRight  $createArea  create an area (system)
     * @param  array<string, RegisteredRight>  $coreBefore  value of a CoreRight => the right of the app it is listed before; the others come last
     * @param  array<string, list<RegisteredRight>>  $includes  value of a right => the rights whoever has it also has (same scope)
     */
    public function __construct(
        array $appRights,
        public RegisteredRight $viewAllAreas,
        public RegisteredRight $manageAllAreas,
        public RegisteredRight $deleteArea,
        public RegisteredRight $createArea,
        array $coreBefore = [],
        private array $includes = [],
    ) {
        $ordered = [];
        foreach ($appRights as $right) {
            foreach (CoreRight::cases() as $core) {
                if (($coreBefore[$core->value] ?? null) === $right) {
                    $ordered[] = $core;
                }
            }
            $ordered[] = $right;
        }
        foreach (CoreRight::cases() as $core) {
            if (! in_array($core, $ordered, true)) {
                $ordered[] = $core;
            }
        }

        $rights = [];
        foreach ($ordered as $right) {
            if (isset($rights[$right->value])) {
                throw new InvalidArgumentException("The right {$right->value} is registered twice.");
            }
            $rights[$right->value] = $right;
        }

        foreach ([[$viewAllAreas, true], [$manageAllAreas, true], [$deleteArea, false], [$createArea, true]] as [$right, $isSystem]) {
            if (($rights[$right->value] ?? null) !== $right || $right->isSystem() !== $isSystem) {
                throw new InvalidArgumentException("The right {$right->value} is not registered or has the wrong scope.");
            }
        }

        foreach ($includes as $value => $included) {
            foreach ($included as $right) {
                if (($rights[$right->value] ?? null) !== $right || ($rights[$value] ?? null)?->scope() !== $right->scope()) {
                    throw new InvalidArgumentException("The right {$value} cannot include {$right->value}: not registered or another scope.");
                }
            }
        }

        $this->rights = $rights;
    }

    /**
     * @return list<RegisteredRight>
     */
    public function all(): array
    {
        return array_values($this->rights);
    }

    /**
     * All rights of one scope, in order.
     *
     * @return list<RegisteredRight>
     */
    public function ofScope(string $scope): array
    {
        return array_values(array_filter($this->rights, fn (RegisteredRight $right): bool => $right->scope() === $scope));
    }

    /**
     * These rights and every right they include, directly or through another one.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    public function withIncluded(array $values): array
    {
        $all = array_values(array_unique($values));

        // The list grows while it is read, so what is included by an included right is found too.
        for ($index = 0; $index < count($all); $index++) {
            foreach ($this->includes[$all[$index]] ?? [] as $right) {
                if (! in_array($right->value, $all, true)) {
                    $all[] = $right->value;
                }
            }
        }

        return $all;
    }

    /** The right with this value, null if there is none. */
    public function find(string $value): ?RegisteredRight
    {
        return $this->rights[$value] ?? null;
    }
}
