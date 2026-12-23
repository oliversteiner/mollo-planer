<?php

namespace App\Core\Search;

/**
 * One reference found in a text: a prefix letter and a number. The prefixes k, t, m, p, i and d name the kind
 * (the planner registers them); the capital M is the number of a milestone inside a project ("M13").
 */
final readonly class Ref
{
    /** The capital prefix of a milestone number. */
    public const string NUMBER = 'M';

    public function __construct(public string $prefix, public int $number) {}

    /** The canonical text, for example "k-1460". The milestone number reads "M13". */
    public function text(): string
    {
        return $this->prefix === self::NUMBER ? 'M'.$this->number : $this->prefix.'-'.$this->number;
    }

    public function isMilestoneNumber(): bool
    {
        return $this->prefix === self::NUMBER;
    }
}
