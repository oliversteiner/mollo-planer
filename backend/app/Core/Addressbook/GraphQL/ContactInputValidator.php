<?php

namespace App\Core\Addressbook\GraphQL;

use App\Core\Addressbook\PostalCode;
use Illuminate\Validation\Rule;
use Nuwave\Lighthouse\Validation\Validator;

/**
 * Address of a contact (Auftrag 39 A, 135): the lengths the QR bill allows, a postal code that fits the country.
 */
class ContactInputValidator extends Validator
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'company' => ['nullable', 'string', 'max:70'],
            'name' => ['required', 'string', 'min:2', 'max:70'],
            'street' => ['required', 'string', 'max:70'],
            'houseNumber' => ['nullable', 'string', 'max:16'],
            'postalCode' => ['required', 'string', new PostalCode('country', (string) config('addressbook.default_country'))],
            'city' => ['required', 'string', 'max:35'],
            'country' => ['sometimes', 'required', 'string', 'regex:/^[A-Z]{2}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()\/.\-]{3,}$/'],
            'locale' => ['nullable', Rule::in((array) config('addressbook.locales'))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.regex' => __('addressbook.phone')];
    }
}
