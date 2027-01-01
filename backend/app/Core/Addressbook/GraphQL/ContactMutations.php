<?php

namespace App\Core\Addressbook\GraphQL;

use App\Core\Addressbook\Contact;

/**
 * Creates, changes and archives contacts, checked by @can (ContactPolicy).
 */
class ContactMutations
{
    /**
     * @param  array{input: array<string, mixed>}  $args
     */
    public function create(mixed $root, array $args): Contact
    {
        return Contact::query()->create(Contact::cleaned($args['input']));
    }

    /**
     * @param  array{id: string, input: array<string, mixed>}  $args
     */
    public function update(mixed $root, array $args): Contact
    {
        $contact = Contact::query()->findOrFail($args['id']);
        $contact->fill(Contact::cleaned($args['input']))->save();

        return $contact;
    }

    /**
     * @param  array{id: string, archived: bool}  $args
     */
    public function archive(mixed $root, array $args): Contact
    {
        return Contact::query()->findOrFail($args['id'])->setArchived($args['archived']);
    }
}
