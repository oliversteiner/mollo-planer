<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class ConsoleLocaleTest extends TestCase
{
    use RefreshDatabase;

    /** What the command prints after the application has announced it, as the real start of artisan does. */
    private function consoleOutput(): string
    {
        $this->start('app:user-role');
        Artisan::call('app:user-role', ['user' => 'nobody@example.com']);

        return Artisan::output();
    }

    private function start(string $command): void
    {
        event(new CommandStarting($command, new ArrayInput([]), new NullOutput));
    }

    public function test_the_config_default_is_english_whatever_the_application_language(): void
    {
        // The shipped default, as long as CONSOLE_LOCALE is not set.
        $this->assertSame('en', (include base_path('config/app.php'))['console_locale']);
    }

    public function test_the_output_is_english_without_console_locale_even_if_the_application_is_german(): void
    {
        app()->setLocale('de');
        config(['app.console_locale' => 'en']);

        $this->assertStringContainsString('No user found', $this->consoleOutput());
    }

    public function test_the_output_is_german_with_console_locale_de_even_if_the_application_is_english(): void
    {
        app()->setLocale('en');
        config(['app.console_locale' => 'de']);

        $this->assertStringContainsString('Kein Nutzer gefunden', $this->consoleOutput());
    }

    public function test_the_queue_worker_and_the_scheduler_keep_the_application_language(): void
    {
        config(['app.console_locale' => 'en']);
        app()->setLocale('de');

        $this->start('app:user-role');
        $this->assertSame('en', app()->getLocale(), 'Any other command switches to the console language.');
        app()->setLocale('de');

        foreach (['queue:work', 'queue:listen', 'schedule:run', 'schedule:work'] as $command) {
            $this->start($command);
            $this->assertSame('de', app()->getLocale(), $command);
        }
    }

    public function test_the_invitation_mail_keeps_the_application_language_not_the_console_one(): void
    {
        Notification::fake();
        config(['app.default_locale' => 'de', 'app.console_locale' => 'en']);

        $this->artisan('app:create-user', ['name' => 'Tina Test', 'email' => 'tina@example.com'])->assertSuccessful();

        Notification::assertSentTo(
            User::where('email', 'tina@example.com')->firstOrFail(),
            UserInvited::class,
            fn (UserInvited $notification): bool => $notification->locale === 'de',
        );
    }
}
