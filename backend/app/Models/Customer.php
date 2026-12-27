<?php

namespace App\Models;

use App\Core\Addressbook\Contact;
use App\Policies\BillingPolicy;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer of the billing (Auftrag 39): a contact of the address book (Auftrag 135) as the planner sees it. A project
 * points at one; invoices go to one. Never deleted once it has invoices, only archived. Only with billing.manage
 * (BillingPolicy).
 */
#[UsePolicy(BillingPolicy::class)]
class Customer extends Contact
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
