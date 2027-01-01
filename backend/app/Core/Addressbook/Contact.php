<?php

namespace App\Core\Addressbook;

use App\Models\Concerns\RecordsCreator;
use Database\Factories\Core\Addressbook\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;

/**
 * A contact of the address book (Auftrag 135): a person or an organization with a structured address, the only form the
 * Swiss QR bill accepts since version 2.3. The module knows nothing of what an app does with it: the app points at a
 * contact with a column of its own or attaches it to a model (Contact::of). Never deleted, only archived.
 *
 * @property int $id
 * @property ContactKind $kind
 * @property string|null $company
 * @property string $name
 * @property string $street
 * @property string|null $house_number
 * @property string $postal_code
 * @property string $city
 * @property string $country
 * @property string|null $email
 * @property string|null $phone
 * @property string $locale
 * @property string|null $notes
 * @property Carbon|null $archived_at
 */
#[Table('addressbook_contacts')]
#[Fillable(['kind', 'company', 'name', 'street', 'house_number', 'postal_code', 'city', 'country', 'email', 'phone', 'locale', 'notes'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory, RecordsCreator;

    protected static function booted(): void
    {
        static::creating(function (self $contact): void {
            $contact->kind ??= ContactKind::fromCompany($contact->company);
            $contact->country ??= (string) config('addressbook.default_country');
            $contact->locale ??= (string) config('addressbook.default_locale');
        });
    }

    protected function casts(): array
    {
        return ['kind' => ContactKind::class, 'archived_at' => 'datetime'];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * The contacts of a model of the app, each in a role the app names («venue», «sponsor»; empty if there is only one):
     * `public function contacts(): MorphToMany { return Contact::of($this); }`.
     *
     * @template TOwner of Model
     *
     * @param  TOwner  $owner
     * @return MorphToMany<self, TOwner>
     */
    public static function of(Model $owner): MorphToMany
    {
        return $owner->morphToMany(self::class, 'contactable', 'addressbook_contactables', relation: 'contacts')->withPivot('role')->withTimestamps();
    }

    /** Archives the contact or brings it back; the day of the first archiving stays. */
    public function setArchived(bool $archived): static
    {
        $this->forceFill(['archived_at' => $archived ? ($this->archived_at ?? now()) : null])->save();

        return $this;
    }

    /**
     * The address as it stands today, the way an app can freeze it (an invoice, for example).
     *
     * @return array{company: string|null, name: string, street: string, houseNumber: string|null, postalCode: string, city: string, country: string}
     */
    public function address(): array
    {
        return [
            'company' => $this->company,
            'name' => $this->name,
            'street' => $this->street,
            'houseNumber' => $this->house_number,
            'postalCode' => $this->postal_code,
            'city' => $this->city,
            'country' => $this->country,
        ];
    }

    /**
     * Input of a form: texts are trimmed, empty optional ones are stored as null. A field that is not in the input stays
     * out, so a client that does not know it yet never clears it.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function cleaned(array $input): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $input);
    }
}
