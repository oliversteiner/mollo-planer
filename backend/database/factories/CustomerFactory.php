<?php

namespace Database\Factories;

use App\Models\Customer;
use Database\Factories\Core\Addressbook\ContactFactory;

/**
 * @extends ContactFactory<Customer>
 */
class CustomerFactory extends ContactFactory
{
    protected $model = Customer::class;
}
