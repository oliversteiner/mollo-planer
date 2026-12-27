<?php

namespace App\Core\Addressbook\GraphQL;

use App\Core\Addressbook\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contacts of the address book, checked by @can (ContactPolicy).
 */
class ContactQueries
{
    /**
     * @param  array{archived?: bool|null}  $args
     * @return Collection<int, Contact>
     */
    public function contacts(mixed $root, array $args): Collection
    {
        return self::sorted(Contact::query(), (bool) ($args['archived'] ?? false))->get();
    }

    /**
     * Either the active or the archived ones, by the name people look for: the company, else the person.
     *
     * @template TContact of Contact
     *
     * @param  Builder<TContact>  $query
     * @return Builder<TContact>
     */
    public static function sorted(Builder $query, bool $archived): Builder
    {
        return ($archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at'))
            ->orderByRaw('COALESCE(company, name)')
            ->orderBy('name');
    }
}
