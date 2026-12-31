<?php

namespace App\Core\Admin;

/**
 * The areas of the administration menu (`php artisan kit`, Auftrag 46). The kit brings its own, an app registers
 * more. An entry only names a command: the menu has no logic of its own.
 */
class AdminMenu
{
    /** @var array<string, array{label: string, command: string}> */
    private array $entries = [];

    /** @param  string  $label  translation key */
    public function register(string $key, string $label, string $command): void
    {
        $this->entries[$key] = ['label' => $label, 'command' => $command];
    }

    /** @return array<string, array{label: string, command: string}> */
    public function entries(): array
    {
        return $this->entries;
    }
}
