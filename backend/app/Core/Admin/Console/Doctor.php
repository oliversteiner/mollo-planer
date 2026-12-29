<?php

namespace App\Core\Admin\Console;

use App\Core\Admin\Check;
use App\Core\Admin\CheckStatus;
use App\Core\Admin\Doctor as Checks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Exit code 0: all fine, 1: warnings, 2: errors, so cron and CI can use it. */
#[Signature('app:doctor {--json : Machine-readable output}')]
#[Description('Check the state of the installation (reads only)')]
class Doctor extends Command
{
    private const MARKS = ['<fg=green>✓</>', '<fg=yellow>!</>', '<fg=red>✗</>'];

    public function handle(Checks $doctor): int
    {
        $checks = $doctor->run();
        $exit = max(array_map(fn (Check $check): int => $check->status->value, $checks));

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'status' => strtolower(CheckStatus::from($exit)->name),
                'checks' => array_map(fn (Check $check): array => [
                    'key' => $check->key,
                    'status' => strtolower($check->status->name),
                    'message' => $check->message,
                ], $checks),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $exit;
        }

        foreach ($checks as $check) {
            $this->line(' '.self::MARKS[$check->status->value].' '.$check->message);
        }

        return $exit;
    }
}
