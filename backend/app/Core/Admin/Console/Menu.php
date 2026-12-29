<?php

namespace App\Core\Admin\Console;

use App\Core\Admin\AdminMenu;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\select;

#[Signature('kit')]
#[Description('Interactive: the menu of the administration commands')]
class Menu extends Command
{
    public function handle(AdminMenu $menu): int
    {
        if (! $this->input->isInteractive()) {
            $this->components->error(__('admin.menu_needs_interaction'));

            return self::FAILURE;
        }

        $entries = $menu->entries();

        while (true) {
            $choice = (string) select(
                label: __('admin.menu_choose'),
                options: [...array_map(fn (array $entry): string => __($entry['label']), $entries), 'quit' => __('admin.menu_quit')],
            );

            if ($choice === 'quit') {
                return self::SUCCESS;
            }

            $this->call($entries[$choice]['command']);
        }
    }
}
