<?php

namespace Tests\Architecture;

/**
 * Reads the App\ classes a PHP file refers to, without loading it: `use` imports, fully qualified names and
 * qualified names resolved against the file's namespace and imports. Enough to see which part of the app a file
 * depends on (Auftrag 123, docs/kit-landkarte.md); it does not resolve dynamic names such as `app('...')`.
 */
final class ClassReferences
{
    /**
     * The App\ classes and namespaces the file refers to, sorted, without the file's own class.
     *
     * @return list<string>
     */
    public static function inFile(string $path): array
    {
        $tokens = token_get_all((string) file_get_contents($path));
        $namespace = '';
        $imports = [];
        $references = [];
        $depth = 0;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (! is_array($token)) {
                if ($token === '{') {
                    $depth++;
                } elseif ($token === '}') {
                    $depth--;
                }

                continue;
            }

            if ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;

                continue;
            }

            if ($token[0] === T_NAMESPACE && $depth === 0) {
                $name = self::nextName($tokens, $i);
                if ($name !== null) {
                    $namespace = $name;
                }

                continue;
            }

            if ($token[0] === T_USE && $depth === 0) {
                foreach (self::readImports($tokens, $i) as $alias => $class) {
                    $imports[$alias] = $class;
                    $references[] = $class;
                }

                continue;
            }

            if ($token[0] === T_NAME_FULLY_QUALIFIED) {
                $references[] = ltrim($token[1], '\\');
            } elseif ($token[0] === T_NAME_QUALIFIED) {
                [$first, $rest] = explode('\\', $token[1], 2);
                $references[] = isset($imports[$first]) ? $imports[$first].'\\'.$rest : $namespace.'\\'.$token[1];
            }
        }

        $references = array_values(array_unique(array_filter(
            $references,
            fn (string $name): bool => str_starts_with($name, 'App\\'),
        )));
        sort($references);

        return $references;
    }

    /**
     * @param  array<int, array{0: int, 1: string, 2: int}|string>  $tokens
     */
    private static function nextName(array $tokens, int &$i): ?string
    {
        $count = count($tokens);
        for ($i++; $i < $count; $i++) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_NAME_QUALIFIED, T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                return ltrim($token[1], '\\');
            }
            if (! is_array($token) || $token[0] !== T_WHITESPACE) {
                return null;
            }
        }

        return null;
    }

    /**
     * Top-level `use` statements, also grouped ones (`use App\X\{A, B as C};`) and `use function`/`use const`.
     *
     * @param  array<int, array{0: int, 1: string, 2: int}|string>  $tokens
     * @return array<string, string> alias => class
     */
    private static function readImports(array $tokens, int &$i): array
    {
        $statement = '';
        $count = count($tokens);
        for ($i++; $i < $count && $tokens[$i] !== ';'; $i++) {
            $statement .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
        }

        $statement = (string) preg_replace('/^\s*(function|const)\s+/', '', $statement);
        $parts = [];
        if (preg_match('/^\s*([\w\\\\]+)\\\\\{(.*)\}\s*$/s', $statement, $group) === 1) {
            foreach (explode(',', $group[2]) as $item) {
                if (trim($item) !== '') {
                    $parts[] = trim($group[1], '\\').'\\'.trim($item);
                }
            }
        } else {
            $parts = array_map('trim', explode(',', $statement));
        }

        $imports = [];
        foreach ($parts as $part) {
            $pieces = preg_split('/\s+as\s+/i', ltrim($part, '\\')) ?: [];
            $class = trim($pieces[0] ?? '');
            if ($class === '') {
                continue;
            }
            $alias = isset($pieces[1]) ? trim($pieces[1]) : substr((string) strrchr('\\'.$class, '\\'), 1);
            $imports[$alias] = $class;
        }

        return $imports;
    }
}
