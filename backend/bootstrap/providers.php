<?php

use App\Core\Accounts\AccountsServiceProvider;
use App\Core\Addressbook\AddressbookServiceProvider;
use App\Core\Admin\AdminServiceProvider;
use App\Core\Agents\AgentsServiceProvider;
use App\Core\Identity\IdentityServiceProvider;
use App\Core\Search\SearchServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    IdentityServiceProvider::class,
    AccountsServiceProvider::class,
    AgentsServiceProvider::class,
    SearchServiceProvider::class,
    AddressbookServiceProvider::class,
    AdminServiceProvider::class,
];
