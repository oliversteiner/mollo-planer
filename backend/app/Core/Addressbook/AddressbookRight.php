<?php

namespace App\Core\Addressbook;

use App\Core\Rights\RegisteredRight;

/**
 * The rights of the address book (Auftrag 135 C). The app registers them with its RightsCatalog, defines a gate of the
 * same name for each (ContactPolicy asks those) and says which of its own rights include them. Never for an agent
 * account, whatever its role: names, addresses and phone numbers of people do not go to an agent. The short texts are in
 * lang/{de,en}/addressbook_rights.php.
 */
enum AddressbookRight: string implements RegisteredRight
{
    /** See the contacts. */
    case ADDRESSBOOK_VIEW = 'addressbook.view';
    /** Create, change and archive contacts. */
    case ADDRESSBOOK_MANAGE = 'addressbook.manage';

    /**
     * For the RightsCatalog: who may change contacts also sees them.
     *
     * @return array<string, list<RegisteredRight>>
     */
    public static function includes(): array
    {
        return [self::ADDRESSBOOK_MANAGE->value => [self::ADDRESSBOOK_VIEW]];
    }

    public function scope(): string
    {
        return self::SCOPE_SYSTEM;
    }

    public function isSystem(): bool
    {
        return true;
    }

    public function holdsWhenArchived(): bool
    {
        return false;
    }

    public function isNeverForAgents(): bool
    {
        return true;
    }

    public function label(?string $locale = null): string
    {
        return (string) __('addressbook_rights.'.$this->value, [], $locale);
    }
}
