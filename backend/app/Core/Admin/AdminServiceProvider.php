<?php

namespace App\Core\Admin;

use App\Core\Admin\Console\Doctor as DoctorCommand;
use App\Core\Admin\Console\Menu;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

/** The administration tools of the kit on the command line (Auftrag 46). */
class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdminMenu::class, function (): AdminMenu {
            $menu = new AdminMenu;
            $menu->register('status', 'admin.area_status', 'app:doctor');

            return $menu;
        });
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([DoctorCommand::class, Menu::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => Cache::forever(Doctor::HEARTBEAT, now()->getTimestamp()))
                ->name('admin-scheduler-heartbeat')
                ->everyMinute();
        });
    }
}
