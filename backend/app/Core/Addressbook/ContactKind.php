<?php

namespace App\Core\Addressbook;

enum ContactKind: string
{
    case PERSON = 'person';
    case ORGANIZATION = 'organization';

    /** What a contact is when nobody says it: one with a company is an organization. */
    public static function fromCompany(?string $company): self
    {
        return trim((string) $company) === '' ? self::PERSON : self::ORGANIZATION;
    }
}
