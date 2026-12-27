<?php

namespace Tests\Feature\Addressbook;

use App\Core\Addressbook\Contact;
use App\Core\Addressbook\ContactKind;
use App\Core\Addressbook\ContactPolicy;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\GraphQL\GraphQLTestCase;

/**
 * The address book (Auftrag 135 A): contacts by their own names in the API, the customers of the billing as the same
 * rows under the old names.
 */
class ContactsTest extends GraphQLTestCase
{
    private const string FIELDS = 'id kind company name postalCode country email phone locale archived';

    private const string CREATE = 'mutation ($input: ContactInput!) { createContact(input: $input) { '.self::FIELDS.' } }';

    private const string UPDATE = 'mutation ($id: ID!, $input: ContactInput!) { updateContact(id: $id, input: $input) { '.self::FIELDS.' } }';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return [...['name' => 'Anna Beispiel', 'street' => 'Seeweg', 'postalCode' => '3000', 'city' => 'Bern'], ...$overrides];
    }

    public function test_a_contact_is_created_changed_archived_and_read(): void
    {
        $created = $this->as('admin')->gql(self::CREATE, ['input' => $this->input(['phone' => ' +41 31 000 00 00 '])])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.createContact.kind', 'PERSON')
            ->assertJsonPath('data.createContact.country', 'CH')
            ->assertJsonPath('data.createContact.locale', 'DE')
            ->assertJsonPath('data.createContact.phone', '+41 31 000 00 00')
            ->json('data.createContact');

        $this->assertSame($this->users['admin']->id, (int) Contact::query()->whereKey($created['id'])->value('created_by'));

        $this->as('admin')->gql(self::UPDATE, ['id' => $created['id'], 'input' => $this->input(['kind' => 'ORGANIZATION', 'company' => 'Beispiel AG'])])
            ->assertJsonPath('data.updateContact.kind', 'ORGANIZATION')
            // Not in the input, so it stays.
            ->assertJsonPath('data.updateContact.phone', '+41 31 000 00 00');

        $this->as('admin')->gql('query ($id: ID!) { contact(id: $id) { company } contacts { id } }', ['id' => $created['id']])
            ->assertJsonPath('data.contact.company', 'Beispiel AG')
            ->assertJsonPath('data.contacts.0.id', $created['id']);

        $this->as('admin')->gql('mutation ($id: ID!) { archiveContact(id: $id, archived: true) { archived } }', ['id' => $created['id']])->assertJsonPath('data.archiveContact.archived', true);
        $this->as('admin')->gql('{ contacts { id } archived: contacts(archived: true) { id } }')
            ->assertJsonPath('data.contacts', [])
            ->assertJsonPath('data.archived.0.id', $created['id']);
    }

    public function test_the_kind_follows_the_company_and_the_country_the_configuration(): void
    {
        config(['addressbook.default_country' => 'DE', 'addressbook.default_locale' => 'en']);

        $this->as('admin')->gql(self::CREATE, ['input' => $this->input(['company' => 'Beispiel GmbH', 'postalCode' => '10115'])])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.createContact.kind', 'ORGANIZATION')
            ->assertJsonPath('data.createContact.country', 'DE')
            ->assertJsonPath('data.createContact.locale', 'EN');
    }

    public function test_a_wrong_postal_code_or_phone_number_is_refused(): void
    {
        foreach (['postalCode' => ['300', __('addressbook.postal_code', ['country' => 'CH'])], 'phone' => ['call me', __('addressbook.phone')]] as $field => [$value, $message]) {
            $errors = $this->as('admin')->gql(self::CREATE, ['input' => $this->input([$field => $value])])->json('errors.0.extensions.validation');
            $this->assertSame(["input.{$field}" => [$message]], $errors);
        }

        $this->assertSame(0, Contact::query()->count());
    }

    public function test_a_customer_is_a_contact_and_an_old_client_never_clears_what_it_does_not_know(): void
    {
        $customer = Customer::factory()->create(['phone' => '031 000 00 00', 'company' => null]);
        $this->assertSame(ContactKind::PERSON, $customer->refresh()->kind);

        $this->as('admin')->gql('{ contacts { id } customers { id kind phone } }')
            ->assertJsonPath('data.contacts.0.id', (string) $customer->id)
            ->assertJsonPath('data.customers.0', ['id' => (string) $customer->id, 'kind' => 'PERSON', 'phone' => '031 000 00 00']);

        $this->as('admin')->gql('mutation ($id: ID!, $input: CustomerInput!) { updateCustomer(id: $id, input: $input) { city kind phone } }', [
            'id' => $customer->id,
            'input' => ['company' => null, 'name' => 'Anna Beispiel', 'street' => 'Seeweg', 'postalCode' => '8000', 'city' => 'Zürich', 'country' => 'CH', 'locale' => 'DE'],
        ])->assertJsonPath('data.updateCustomer', ['city' => 'Zürich', 'kind' => 'PERSON', 'phone' => '031 000 00 00']);
    }

    public function test_only_people_with_the_billing_see_or_change_contacts(): void
    {
        $contact = Contact::factory()->create();

        foreach (['{ contacts { id } }', "{ contact(id: {$contact->id}) { id } }", "mutation { archiveContact(id: {$contact->id}, archived: true) { id } }"] as $query) {
            $this->as('owner')->gql($query)->assertJsonPath('errors.0.message', __('graphql.unauthorized'));
        }

        $this->assertFalse($contact->refresh()->isArchived());

        $agent = User::factory()->create(['is_agent' => true, 'role_id' => Role::query()->where('key', 'admin')->value('id')]);
        Rights::clearCache();
        $this->assertFalse(Gate::forUser($agent)->allows(ContactPolicy::VIEW));
        $this->assertFalse(Gate::forUser($agent)->allows('update', $contact));
        $this->assertTrue(Gate::forUser($this->users['admin'])->allows('update', $contact));
    }

    public function test_a_model_of_the_app_holds_contacts_in_roles(): void
    {
        $contact = Contact::factory()->create();
        $venue = new class extends Model
        {
            protected $table = 'projects';

            /** @return MorphToMany<Contact, $this> */
            public function contacts(): MorphToMany
            {
                return Contact::of($this);
            }
        };
        $venue = $venue->newQuery()->findOrFail($this->project->id);

        $venue->contacts()->attach($contact, ['role' => 'venue']);
        $venue->contacts()->attach($contact, ['role' => 'billing']);

        $this->assertSame(['billing', 'venue'], $venue->contacts()->get()->pluck('pivot.role')->sort()->values()->all());
    }
}
