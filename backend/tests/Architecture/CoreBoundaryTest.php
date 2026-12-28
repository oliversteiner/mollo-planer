<?php

namespace Tests\Architecture;

use App\Models\Concerns\HasPlannerRelations;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The border between the kit and the planner (Auftrag 123, docs/kit-landkarte.md, docs/starter-kit.md): code under
 * App\Core uses only App\Core and the classes the map rates core or identity (core-basis.php). Every other import
 * is the domain of the planner and is allowed only while it is listed in core-exceptions.php. Both lists can only
 * shrink. Reads the files with the tokenizer, without booting the app, so it takes well under a second.
 */
class CoreBoundaryTest extends TestCase
{
    /**
     * Namespaces of the kit that are built new after the map (search, push, activity log, admin tools, MCP, address book, translations): they start
     * clean and get no exceptions. A namespace that does not exist yet is skipped.
     */
    private const array CLEAN_NAMESPACES = ['Search', 'Push', 'Activity', 'Admin', 'Mcp', 'Addressbook', 'Translation'];

    public function test_core_imports_nothing_of_the_planner_beyond_the_known_exceptions(): void
    {
        $found = $this->importsOfThePlanner();
        $known = array_map(fn (array $entry): string => $entry['class'].' -> '.$entry['imports'], $this->exceptions());

        $new = array_values(array_diff($found, $known));
        $gone = array_values(array_diff($known, $found));

        $this->assertSame([], $new, "App\\Core imports the planner. Use a contract or a registration instead (docs/kit-landkarte.md):\n".implode("\n", $new));
        $this->assertSame([], $gone, "These imports are gone: take them off tests/Architecture/core-exceptions.php:\n".implode("\n", $gone));
    }

    public function test_exceptions_are_listed_once_and_name_their_step(): void
    {
        $keys = [];
        foreach ($this->exceptions() as $entry) {
            $this->assertStringStartsWith('App\\Core\\', $entry['class']);
            $this->assertMatchesRegularExpression('/^(K\d+|H\d+) · /', $entry['until'], "{$entry['class']} needs the step that removes it.");
            $keys[] = $entry['class'].' -> '.$entry['imports'];
        }

        $this->assertSame(array_unique($keys), $keys, 'An exception is listed twice.');
    }

    #[DataProvider('cleanNamespaces')]
    public function test_new_kit_namespaces_have_no_exceptions(string $namespace): void
    {
        if (! is_dir($this->appPath('Core/'.$namespace))) {
            $this->markTestSkipped("App\\Core\\{$namespace} does not exist yet.");
        }

        $prefix = "App\\Core\\{$namespace}\\";
        $listed = array_filter($this->exceptions(), fn (array $entry): bool => str_starts_with($entry['class'], $prefix));

        $this->assertSame([], array_values($listed), "App\\Core\\{$namespace} starts clean: no exceptions.");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cleanNamespaces(): array
    {
        return array_combine(self::CLEAN_NAMESPACES, array_map(fn (string $namespace): array => [$namespace], self::CLEAN_NAMESPACES));
    }

    public function test_basis_list_names_classes_that_are_still_outside_core(): void
    {
        foreach ($this->basis() as $class) {
            $this->assertFalse(str_starts_with($class, 'App\\Core\\'), "{$class} is in App\\Core: take it off core-basis.php.");
            $this->assertFileExists($this->appPath(str_replace('\\', '/', substr($class, 4)).'.php'), "{$class} is gone (moved?): take it off core-basis.php.");
        }

        $this->assertSame(array_values(array_unique($this->basis())), $this->basis(), 'A class is listed twice in core-basis.php.');
    }

    public function test_basis_list_agrees_with_the_map(): void
    {
        $map = (string) file_get_contents(dirname(__DIR__, 3).'/docs/kit-landkarte.md');

        foreach ($this->basis() as $class) {
            $row = '| `'.substr($class, 4).'` | ';
            $this->assertTrue(
                str_contains($map, $row.'core |') || str_contains($map, $row.'identity |'),
                "{$class} is not rated core or identity in docs/kit-landkarte.md.",
            );
        }
    }

    /**
     * User moves into App\Core with K6. Until then it stays free of the planner (Auftrag 126, K3a): relations to the
     * domain belong into the trait.
     */
    public function test_user_knows_the_planner_only_through_its_trait(): void
    {
        $allowed = [...$this->basis(), HasPlannerRelations::class];
        $planner = array_filter(
            ClassReferences::inFile($this->appPath('Models/User.php')),
            fn (string $reference): bool => ! str_starts_with($reference, 'App\\Core\\') && ! in_array($reference, $allowed, true),
        );

        $this->assertSame([], array_values($planner), 'App\\Models\\User uses the planner. Put it into App\\Models\\Concerns\\HasPlannerRelations.');
    }

    /**
     * Deleting an account is basis (Auftrag 126, K3b): the planner takes part only through Core\Accounts\AccountHoldings.
     */
    #[DataProvider('accountDeletion')]
    public function test_deleting_an_account_knows_nothing_of_the_planner(string $file): void
    {
        // User is basis by its content, but rated mixed until it moves (K6).
        $allowed = [...$this->basis(), User::class];
        $planner = array_filter(
            ClassReferences::inFile($this->appPath($file)),
            fn (string $reference): bool => ! str_starts_with($reference, 'App\\Core\\') && ! in_array($reference, $allowed, true),
        );

        $this->assertSame([], array_values($planner), "{$file} uses the planner. Implement App\\Core\\Accounts\\AccountHoldings instead.");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function accountDeletion(): array
    {
        return ['service' => ['Services/UserDeletion.php'], 'observer' => ['Observers/UserObserver.php'], 'command' => ['Console/Commands/UserDelete.php']];
    }

    /**
     * Every import of a class under App\Core that is neither App\Core nor rated core or identity, as "class -> import".
     *
     * @return list<string>
     */
    private function importsOfThePlanner(): array
    {
        $basis = array_flip($this->basis());
        $found = [];

        foreach (Finder::create()->files()->in($this->appPath('Core'))->name('*.php')->sortByName() as $file) {
            $class = 'App\\Core\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            foreach (ClassReferences::inFile($file->getPathname()) as $reference) {
                if ($reference === $class || str_starts_with($reference, 'App\\Core\\') || isset($basis[$reference])) {
                    continue;
                }
                $found[] = $class.' -> '.$reference;
            }
        }

        return $found;
    }

    /**
     * @return list<array{class: string, imports: string, until: string}>
     */
    private function exceptions(): array
    {
        return require __DIR__.'/core-exceptions.php';
    }

    /**
     * @return list<string>
     */
    private function basis(): array
    {
        return require __DIR__.'/core-basis.php';
    }

    private function appPath(string $path): string
    {
        return dirname(__DIR__, 2).'/app/'.$path;
    }
}
