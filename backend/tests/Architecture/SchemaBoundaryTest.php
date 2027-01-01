<?php

namespace Tests\Architecture;

use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\TypeExtensionNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Visitor;
use PHPUnit\Framework\TestCase;

/**
 * The border between the kit and the planner in the GraphQL schema (Auftrag 156): the files in graphql/core,
 * graphql/identity and graphql/addressbook move into the kit as they are, so they name no type of the app. The app adds its part with
 * `extend type`, `extend enum`. The base does not know the identity module either.
 */
class SchemaBoundaryTest extends TestCase
{
    public function test_the_base_names_no_type_of_the_app(): void
    {
        $app = $this->defined($this->files('*.graphql'));
        $this->assertContains('Project', $app);
        $this->assertNotContains('User', $app);

        $found = [...$this->uses('core/*.graphql', $app), ...$this->uses('identity/*.graphql', $app), ...$this->uses('addressbook/*.graphql', $app)];
        $known = array_keys(require __DIR__.'/core-schema-exceptions.php');

        $this->assertSame([], array_values(array_diff($found, $known)), 'The base names a type of the planner. Add the field with `extend type` in a file of the app.');
        $this->assertSame([], array_values(array_diff($known, $found)), 'No longer needed: take it off tests/Architecture/core-schema-exceptions.php.');
    }

    public function test_the_base_names_no_type_of_the_identity_module(): void
    {
        $identity = $this->defined($this->files('identity/*.graphql'));
        $this->assertContains('Passkey', $identity);

        $this->assertSame([], $this->uses('core/*.graphql', $identity));
    }

    public function test_the_base_names_no_type_of_the_address_book(): void
    {
        $addressbook = $this->defined($this->files('addressbook/*.graphql'));
        $this->assertContains('Contact', $addressbook);

        $this->assertSame([], [...$this->uses('core/*.graphql', $addressbook), ...$this->uses('identity/*.graphql', $addressbook)]);
    }

    public function test_every_file_is_part_of_the_schema(): void
    {
        preg_match_all('/^#import (\S+)$/m', (string) file_get_contents($this->path('schema.graphql')), $imports);
        $files = array_keys([...$this->files('*.graphql'), ...$this->files('core/*.graphql'), ...$this->files('identity/*.graphql'), ...$this->files('addressbook/*.graphql')]);

        $this->assertEqualsCanonicalizing($files, $imports[1]);
    }

    /**
     * @return array<string, string> name => source, without the file that only imports
     */
    private function files(string $pattern): array
    {
        $files = [];
        foreach (glob($this->path($pattern)) ?: [] as $file) {
            if (basename($file) !== 'schema.graphql') {
                $files[substr($file, strlen($this->path('')))] = (string) file_get_contents($file);
            }
        }
        $this->assertNotEmpty($files);

        return $files;
    }

    /**
     * @param  array<string, string>  $files
     * @return list<string> the types these files define, not those they extend
     */
    private function defined(array $files): array
    {
        $names = [];
        foreach ($files as $source) {
            foreach (Parser::parse($source, ['noLocation' => true])->definitions as $definition) {
                if (! $definition instanceof TypeExtensionNode && isset($definition->name)) {
                    $names[] = $definition->name->value;
                }
            }
        }

        return $names;
    }

    /**
     * @param  list<string>  $types
     * @return list<string> "file -> type" for each of these types a file names or extends
     */
    private function uses(string $pattern, array $types): array
    {
        $found = [];
        foreach ($this->files($pattern) as $name => $source) {
            Visitor::visit(Parser::parse($source, ['noLocation' => true]), ['enter' => function (Node $node) use (&$found, $name, $types): void {
                $type = $node->kind === 'NamedType' || $node instanceof TypeExtensionNode ? $node->name->value : null;
                if ($type !== null && in_array($type, $types, true)) {
                    $found["{$name} -> {$type}"] = true;
                }
            }]);
        }

        return array_keys($found);
    }

    private function path(string $path): string
    {
        return dirname(__DIR__, 2).'/graphql/'.$path;
    }
}
