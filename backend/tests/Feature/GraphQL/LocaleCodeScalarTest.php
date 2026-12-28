<?php

namespace Tests\Feature\GraphQL;

use App\Core\Addressbook\Contact;
use App\Core\Locales;
use App\GraphQL\Scalars\LocaleCode;
use App\Models\Project;
use App\Models\Template;
use GraphQL\Error\Error;
use GraphQL\Error\SerializationError;
use GraphQL\Language\Parser;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Auftrag 164 F: the enum Locale became the scalar LocaleCode. Clients in use (the iOS app) read "DE" and "EN" and send them,
 * so the output stays as it was; the input takes both cases.
 */
class LocaleCodeScalarTest extends GraphQLTestCase
{
    private const string CREATE = 'mutation ($in: CreateProjectInput!) { createProject(input: $in) { id locale } }';

    /** @return array<string, array{string, string, string}> */
    public static function spellings(): array
    {
        return ['DE' => ['DE', 'de', 'DE'], 'de' => ['de', 'de', 'DE'], 'EN' => ['EN', 'en', 'EN'], 'en' => ['en', 'en', 'EN']];
    }

    #[DataProvider('spellings')]
    public function test_both_cases_are_read_and_capitals_are_written(string $sent, string $stored, string $shown): void
    {
        // As a variable, in quotes and, like the enum before, without quotes.
        $created = [
            $this->as('admin')->gql(self::CREATE, ['in' => ['name' => 'Variable', 'locale' => $sent]]),
            $this->as('admin')->gql('mutation { createProject(input: {name: "Quotes", locale: "'.$sent.'"}) { id locale } }'),
            $this->as('admin')->gql('mutation { createProject(input: {name: "Name", locale: '.$sent.'}) { id locale } }'),
        ];

        foreach ($created as $response) {
            $response->assertJsonMissingPath('errors')->assertJsonPath('data.createProject.locale', $shown);
            $this->assertSame($stored, Project::query()->findOrFail($response->json('data.createProject.id'))->locale);
        }

        $id = $created[0]->json('data.createProject.id');
        $this->as('admin')->gql('query ($id: ID!) { project(id: $id) { locale } }', ['id' => $id])->assertJsonPath('data.project.locale', $shown);
    }

    public function test_a_project_without_a_language_gets_the_default_of_the_app(): void
    {
        $this->as('admin')->gql(self::CREATE, ['in' => ['name' => 'Neu']])->assertJsonPath('data.createProject.locale', 'EN');
        $this->as('admin')->gql(self::CREATE, ['in' => ['name' => 'Null', 'locale' => null]])->assertJsonPath('data.createProject.locale', 'EN');
    }

    public function test_a_code_that_is_not_in_the_list_is_refused(): void
    {
        foreach (['xx', 'deutsch', 1, true] as $value) {
            $this->as('admin')->gql(self::CREATE, ['in' => ['name' => 'Neu', 'locale' => $value]])
                ->assertJsonPath('errors.0.message', fn (string $message): bool => str_contains($message, 'LocaleCode must be the code of a language of the app'));
        }

        $this->assertSame(0, Project::query()->where('name', 'Neu')->count());
    }

    /** French is a language of the interface, but not of planer-v2, of the mails and of the invoices. */
    public function test_a_language_of_the_interface_only_is_refused_where_there_are_no_texts_for_it(): void
    {
        $this->assertTrue(app(Locales::class)->isAvailable('fr'));
        $address = ['name' => 'Anna Beispiel', 'street' => 'Seeweg', 'postalCode' => '3000', 'city' => 'Bern', 'country' => 'CH', 'locale' => 'FR'];
        $label = ['names' => [['locale' => 'DE', 'name' => 'Bau']], 'color' => 'RED'];

        $refused = [
            'input.locale' => [
                [self::CREATE, ['in' => ['name' => 'Neu', 'locale' => 'FR']]],
                ['mutation ($id: ID!) { updateProject(id: $id, input: {locale: FR}) { id } }', ['id' => $this->project->id]],
                ['mutation ($in: TemplateInput!) { createTemplate(input: $in) { id } }', ['in' => ['name' => 'Neu', 'locale' => 'fr', 'labels' => [$label]]]],
                ['mutation ($in: ContactInput!) { createContact(input: $in) { id } }', ['in' => $address]],
                ['mutation ($in: CustomerInput!) { createCustomer(input: $in) { id } }', ['in' => $address]],
            ],
            'locale' => [['mutation { sampleInvoicePdf(locale: FR) { fileName } }', []]],
            'input.labels.0.names.fr' => [
                ['mutation ($in: TemplateInput!) { createTemplate(input: $in) { id } }', ['in' => ['name' => 'Neu', 'locale' => 'DE', 'labels' => [['names' => [['locale' => 'FR', 'name' => 'Chantier']], 'color' => 'RED']]]]],
            ],
        ];

        foreach ($refused as $field => $requests) {
            foreach ($requests as [$query, $variables]) {
                $this->assertSame([$field], array_keys((array) $this->as('admin')->gql($query, $variables)->json('errors.0.extensions.validation')), $query);
            }
        }

        $this->assertSame('de', $this->project->refresh()->locale);
        $this->assertSame(0, Project::query()->where('name', 'Neu')->count() + Template::query()->where('name', 'Neu')->count() + Contact::query()->count());
    }

    public function test_the_code_is_written_in_capitals_and_read_as_the_list_writes_it(): void
    {
        $language = ['region' => 'pt-BR', 'name' => 'Português', 'direction' => 'ltr', 'platform' => 'web', 'ui' => true];
        $this->app->instance(Locales::class, new Locales(['default' => 'pt-BR', 'source' => 'pt-BR', 'locales' => [
            [...$language, 'code' => 'pt-BR', 'status' => 'stable'],
            [...$language, 'code' => 'xx', 'status' => 'draft'],
        ]]));
        $scalar = new LocaleCode;

        $this->assertSame('PT-BR', $scalar->serialize('pt-BR'));
        $this->assertSame('PT-BR', $scalar->serialize(\App\Core\LocaleCode::from('pt-BR')));
        $this->assertSame('pt-BR', $scalar->parseValue('PT-BR'));
        $this->assertSame('pt-BR', $scalar->parseValue('pt-br'));
        // A code that left the list stays readable.
        $this->assertSame('RM', $scalar->serialize('rm'));

        foreach ([fn () => $scalar->parseValue('XX'), fn () => $scalar->parseValue(''), fn () => $scalar->parseValue(null), fn () => $scalar->parseLiteral(Parser::valueLiteral('1'))] as $refused) {
            $this->assertThrows($refused, Error::class);
        }
        $this->assertThrows(fn () => $scalar->serialize(null), SerializationError::class);
    }
}
