<?php

namespace Tests\Unit;

use App\Core\Search\Ref;
use App\Core\Search\RefParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The cases are in tests/Fixtures/refs.json; the frontend parser reads the same file. */
class RefParserTest extends TestCase
{
    /** @return array<string, array{string, bool, list<array{string, int}>}> */
    public static function cases(): array
    {
        $file = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/refs.json'), true, flags: JSON_THROW_ON_ERROR);

        $cases = [];
        foreach ($file['cases'] as $case) {
            $cases[$case['name']] = [$case['input'], $case['withProject'], $case['refs']];
        }

        return $cases;
    }

    /**
     * @param  list<array{string, int}>  $expected
     */
    #[DataProvider('cases')]
    public function test_it_reads_the_references_of_a_text(string $input, bool $withProject, array $expected): void
    {
        $found = array_map(fn (Ref $ref): array => [$ref->prefix, $ref->number], RefParser::parse($input, $withProject));

        $this->assertSame($expected, $found);
    }
}
