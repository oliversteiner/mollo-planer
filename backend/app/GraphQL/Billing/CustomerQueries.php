<?php

namespace App\GraphQL\Billing;

use App\Core\Addressbook\GraphQL\ContactQueries;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection;

/**
 * Customers of the billing (Auftrag 39 A), checked by @can (billing.manage).
 */
class CustomerQueries
{
    /**
     * @param  array{archived?: bool|null}  $args
     * @return Collection<int, Customer>
     */
    public function customers(mixed $root, array $args): Collection
    {
        return ContactQueries::sorted(Customer::query(), (bool) ($args['archived'] ?? false))->get();
    }
}
