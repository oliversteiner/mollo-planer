<?php

namespace App\Core\Rights;

use BackedEnum;

/**
 * A right the code can ask for (Auftrag 125, K2b). There are two sources: CoreRight holds the rights of the base, the
 * app has an enum of its own and registers it in the RightsCatalog. Both are enums, so a right is a type and never a
 * loose text; its value is what the tables and the GraphQL enum Right carry.
 *
 * A right is in exactly one of the enums. Two cases with the same value would not be equal (===) and are refused by
 * the catalog.
 */
interface RegisteredRight extends BackedEnum
{
    /** The scope of rights that hold in one area. The value is stored in the tables, hence the name. */
    public const string SCOPE_PROJECT = 'project';

    /** The scope of rights that hold in the whole app. */
    public const string SCOPE_SYSTEM = 'system';

    /** Exactly one scope: SCOPE_PROJECT or SCOPE_SYSTEM. */
    public function scope(): string;

    public function isSystem(): bool;

    /** Still holds in an archived area. */
    public function holdsWhenArchived(): bool;

    /** An agent account never has it, whatever its role (Rights::neverForAgents). */
    public function isNeverForAgents(): bool;

    /** Short text for the settings page. */
    public function label(?string $locale = null): string;
}
