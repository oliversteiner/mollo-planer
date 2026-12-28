<?php

namespace App\Core\Translation;

use App\Core\Locales;

/** Adds a language to config/locales.json, one line per language as people write it. */
final readonly class LocaleListFile
{
    public function __construct(private string $path) {}

    /** @param array{code: string, region: string, name: string, direction: string, status: string, platform: string, ui: bool} $row */
    public function add(array $row): void
    {
        $list = json_decode((string) file_get_contents($this->path), true, 512, JSON_THROW_ON_ERROR);
        $list['locales'][] = $row;

        // A list that could not be read again is not written.
        new Locales($list);

        $encode = fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $pairs = fn (array $row): string => implode(', ', array_map(fn (string $key): string => $encode($key).': '.$encode($row[$key]), array_keys($row)));
        $rows = implode(",\n", array_map(fn (array $row): string => "    { {$pairs($row)} }", $list['locales']));

        file_put_contents($this->path, "{\n  \"default\": {$encode($list['default'])},\n  \"source\": {$encode($list['source'])},\n  \"locales\": [\n{$rows}\n  ]\n}\n");
    }
}
