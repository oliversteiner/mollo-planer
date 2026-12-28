<?php

/*
 * The address book of the kit (App\Core\Addressbook). Who may use it is not set here, it is a question of rights
 * (AddressbookRight).
 */

return [

    // Country (ISO code, two letters) of a contact that comes without one; also decides the form of its postal code.
    'default_country' => env('ADDRESSBOOK_DEFAULT_COUNTRY', 'CH'),

    // Language in which to write to a contact that comes without one.
    'default_locale' => env('ADDRESSBOOK_DEFAULT_LOCALE', 'de'),

    // Languages a contact can have: those the app has letters and invoices in, fewer than those of the interface.
    'locales' => ['de', 'en'],

];
