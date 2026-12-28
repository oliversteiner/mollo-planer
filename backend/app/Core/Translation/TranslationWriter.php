<?php

namespace App\Core\Translation;

/** Writes the files of a language in the form of the source: same order, same nesting. */
final readonly class TranslationWriter
{
    /** @param string $root The folder of the repository */
    public function __construct(private string $root) {}

    /** The path of a file, relative to the root: "backend/lang/*\/mail.php" for "fr" → "backend/lang/fr/mail.php". */
    public static function path(string $file, string $locale): string
    {
        return str_replace(['/locales/*.', '/lang/*'], ["/locales/{$locale}.", "/lang/{$locale}"], $file);
    }

    /**
     * @param  array<array-key, mixed>  $source  The file in the source language, nested
     * @param  array<string, string>  $texts  Key in dot notation => text; what is missing is written empty
     */
    public function write(string $file, string $locale, array $source, array $texts): void
    {
        $data = $file === TranslationFiles::SENTENCES
            ? array_merge(array_map(fn (): string => '', $source), array_intersect_key($texts, $source))
            : self::fill($source, $texts);
        $path = $this->root.'/'.self::path($file, $locale);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, str_ends_with($file, '.php') ? "<?php\n\nreturn ".self::php($data).";\n" : self::json($data));
    }

    /** JSON as the files of the frontend are written: two spaces, a line break at the end. */
    public static function json(mixed $data): string
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return preg_replace_callback('/^ +/m', fn (array $indent): string => str_repeat(' ', intdiv(strlen($indent[0]), 2)), $json)."\n";
    }

    /** A file with comments of a person is not written anew: they would be lost. */
    public function hasComments(string $file, string $locale): bool
    {
        $path = $this->root.'/'.self::path($file, $locale);

        return str_ends_with($file, '.php') && is_file($path)
            && array_filter(token_get_all((string) file_get_contents($path)), fn (array|string $token): bool => is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) !== [];
    }

    /**
     * @param  array<array-key, mixed>  $source
     * @param  array<string, string>  $texts
     * @return array<array-key, mixed>
     */
    private static function fill(array $source, array $texts, string $prefix = ''): array
    {
        $filled = [];

        foreach ($source as $key => $value) {
            $filled[$key] = is_array($value) ? self::fill($value, $texts, "{$prefix}{$key}.") : ($texts["{$prefix}{$key}"] ?? '');
        }

        return $filled;
    }

    /** @param array<array-key, mixed> $data */
    private static function php(array $data, string $indent = ''): string
    {
        $lines = '';

        foreach ($data as $key => $value) {
            $lines .= "{$indent}    ".var_export($key, true).' => '.(is_array($value) ? self::php($value, "{$indent}    ") : var_export((string) $value, true)).",\n";
        }

        return $data === [] ? '[]' : "[\n{$lines}{$indent}]";
    }
}
