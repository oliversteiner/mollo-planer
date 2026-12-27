<?php

namespace Tests\Unit;

use App\Core\Addressbook\AddressbookRight;
use App\Core\Rights\CoreRight;
use App\Enums\IdeaKind;
use App\Enums\InvoiceStatus;
use App\Enums\ItemStatus;
use App\Enums\KanbanPerson;
use App\Enums\KanbanScope;
use App\Enums\Locale;
use App\Enums\Right;
use App\Enums\TaskStatus;
use App\Support\PlannerRights;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * graphql-php serializes a PHP enum by its case name. So every PHP case
 * must be named like the GraphQL value and carry the same @enum(value).
 */
class GraphqlEnumBindingTest extends TestCase
{
    /**
     * @return array<string, array{class-string<\BackedEnum>}>
     */
    public static function enums(): array
    {
        return [
            'ItemStatus' => [ItemStatus::class],
            'TaskStatus' => [TaskStatus::class],
            'Locale' => [Locale::class],
            'InvoiceStatus' => [InvoiceStatus::class],
            'IdeaKind' => [IdeaKind::class],
            'KanbanScope' => [KanbanScope::class],
            'KanbanPerson' => [KanbanPerson::class],
        ];
    }

    /**
     * @param  class-string<\BackedEnum>  $enum
     */
    #[DataProvider('enums')]
    public function test_php_enum_matches_graphql_enum(string $enum): void
    {
        $this->assertSame($this->inSchema(class_basename($enum)), $this->namesAndValues($enum::cases()));
    }

    /**
     * The enum Right is composed of the rights of the base (CoreRight, core/rights.graphql), of the planner
     * (App\Enums\Right, `extend enum Right`) and of the address book (AddressbookRight, the same): each part exactly the values of its PHP enum, in its order, and together
     * the registered ones. The schema is the contract, so nothing is lost in a move.
     */
    public function test_registered_rights_match_the_graphql_enum_right(): void
    {
        $core = $this->inSchema('Right');
        $planner = $this->inSchema('Right', 'extend enum');
        $addressbook = $this->inSchema('Right', 'extend enum', 'addressbook/');

        $this->assertSame($this->namesAndValues(CoreRight::cases()), $core);
        $this->assertSame($this->namesAndValues(Right::cases()), $planner);
        $this->assertSame($this->namesAndValues(AddressbookRight::cases()), $addressbook);
        $this->assertCount(45, [...$core, ...$planner, ...$addressbook]);
        $this->assertEqualsCanonicalizing([...$core, ...$planner, ...$addressbook], $this->namesAndValues(PlannerRights::catalog()->all()));
    }

    /**
     * @param  array<\BackedEnum>  $cases
     * @return array<string, int|string>
     */
    private function namesAndValues(array $cases): array
    {
        return array_combine(array_column($cases, 'name'), array_column($cases, 'value'));
    }

    /**
     * @return array<string, string> name => value
     */
    private function inSchema(string $graphqlName, string $keyword = 'enum', string $folders = '{,core/,identity/,addressbook/}'): array
    {
        $schema = implode("\n", array_map(
            fn (string $file): string => (string) file_get_contents($file),
            glob(__DIR__."/../../graphql/{$folders}*.graphql", GLOB_BRACE) ?: [],
        ));

        $this->assertSame(
            1,
            preg_match('/^'.$keyword.' '.$graphqlName.' \{(.*?)^\}/ms', $schema, $block),
            "Enum {$graphqlName} not found in the schema.",
        );
        preg_match_all('/^\s*([A-Z_]+) @enum\(value: "([^"]+)"\)/m', $block[1], $matches);
        $inSchema = array_combine($matches[1], $matches[2]);

        $this->assertNotEmpty($inSchema);

        return $inSchema;
    }
}
