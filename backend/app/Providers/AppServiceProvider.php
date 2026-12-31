<?php

namespace App\Providers;

use App\Assistant\ClaudeTranslator;
use App\Console\ConsoleLocale;
use App\Core\Accounts\AccountHoldings;
use App\Core\Addressbook\AddressbookRight;
use App\Core\Admin\AdminMenu;
use App\Core\Agents\AgentAreas;
use App\Core\Locales;
use App\Core\Mcp\McpRegistry;
use App\Core\Rights\AreaDirectory;
use App\Core\Rights\RightsCatalog;
use App\Core\Search\SearchServiceProvider;
use App\Core\Translation\DraftTranslations;
use App\Core\Translation\FilledTextsLoader;
use App\Core\Translation\LocaleChecker;
use App\Core\Translation\TextTranslator;
use App\Mcp\PlannerMcp;
use App\Models\User;
use App\Planer\PlanerRevision;
use App\Search\DocumentSearchKind;
use App\Search\IdeaSearchKind;
use App\Search\MilestoneSearchKind;
use App\Search\ProjectSearchKind;
use App\Search\TaskSearchKind;
use App\Search\TodoSearchKind;
use App\Search\TrashVisibility;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\InvoicePdfRenderer;
use App\Services\DocumentAccessService;
use App\Services\PlannerAccountHoldings;
use App\Services\ProjectAgentAreas;
use App\Services\ProjectAreaDirectory;
use App\Services\TaskNotifier;
use App\Support\DeploymentEnvironment;
use App\Support\PasswordPolicy;
use App\Support\PlannerRights;
use App\Support\Rights;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One list of languages for backend, frontend and manual (Auftrag 164).
        $this->app->singleton(Locales::class, fn (): Locales => Locales::fromFile(base_path('../config/locales.json')));
        $this->app->bind(LocaleChecker::class, fn (Application $app): LocaleChecker => new LocaleChecker(base_path('..'), $app->make(Locales::class)));
        $this->app->bind(DraftTranslations::class, fn (Application $app): DraftTranslations => new DraftTranslations(base_path('..'), $app->make(Locales::class), $app->make(LocaleChecker::class)));
        $this->app->bind(TextTranslator::class, ClaudeTranslator::class);
        // An empty text counts as missing and shows the English one.
        $this->app->extend('translation.loader', fn (FileLoader $loader, Application $app): FilledTextsLoader => new FilledTextsLoader($app->make('files'), $loader->paths()));

        // The rights of the planner, registered with the base (Auftrag 125, K2b).
        $this->app->singleton(RightsCatalog::class, fn (): RightsCatalog => PlannerRights::catalog());

        // The MCP server of the planner: name, instructions and tools (Auftrag 154 A).
        $this->app->singleton(McpRegistry::class, fn (): McpRegistry => PlannerMcp::registry());

        // The areas agents work in are the projects (Auftrag 125, K2c).
        $this->app->bind(AgentAreas::class, ProjectAgentAreas::class);

        // The areas of the planner, found by id (Auftrag 126, K3a).
        $this->app->bind(AreaDirectory::class, ProjectAreaDirectory::class);

        // What the planner holds for an account that is to be deleted (Auftrag 126, K3b).
        $this->app->tag([PlannerAccountHoldings::class], AccountHoldings::TAG);

        // The kinds of the search by reference (Auftrag 127); the base (App\Core\Search) knows none of them.
        $this->app->scoped(TrashVisibility::class);
        $this->app->tag([TaskSearchKind::class, TodoSearchKind::class, MilestoneSearchKind::class, ProjectSearchKind::class, IdeaSearchKind::class, DocumentSearchKind::class], SearchServiceProvider::TAG);

        // The PDF of an issued invoice (Auftrag 39 C).
        $this->app->bind(InvoicePdfRenderer::class, InvoicePdf::class);

        // One instance per request, so withoutAssignmentMails() reaches the
        // notifier the GraphQL mutations use.
        $this->app->scoped(TaskNotifier::class);

        // Remembers the projects of one transaction; per request and per queued job.
        $this->app->scoped(PlanerRevision::class);

        // Remembers the shares read for a list of documents; per request.
        $this->app->scoped(DocumentAccessService::class);

        // The check against known leaked passwords waits 3 seconds at most (Laravel's own: 30).
        $this->app->extend(UncompromisedVerifier::class, PasswordPolicy::verifier());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The areas of the app in the administration menu of the kit (Auftrag 46).
        $this->callAfterResolving(AdminMenu::class, fn (AdminMenu $menu) => $menu->register('users', 'admin.area_users', 'planer:user'));

        Password::defaults(fn (): Password => PasswordPolicy::defaults());

        // TEST holds the real planning data (Auftrag 37 D): on both server environments (staging, production) the commands that
        // empty or replace the database refuse to run, with or without --force: migrate:fresh, migrate:refresh, migrate:reset,
        // migrate:rollback, db:wipe and db:seed.
        // DB::prohibitDestructiveCommands() leaves db:seed out, so it is added here.
        DB::prohibitDestructiveCommands(DeploymentEnvironment::isLive());
        SeedCommand::prohibit(DeploymentEnvironment::isLive());

        // Outside the live environments (production and staging), loading a relation per row (N+1) is an error.
        // GraphQL lists batch-load instead (@with, ProgressBatchLoader).
        Model::preventLazyLoading(! DeploymentEnvironment::isLive());

        // Escape Markdown links and HTML in values echoed into mails, so a
        // task title like "[Click](https://evil.example)" stays plain text.
        Markdown::withSecuredEncoding();

        // The address book asks gates with the names of its rights (ContactPolicy, Auftrag 135 C).
        foreach (AddressbookRight::cases() as $right) {
            Gate::define($right->value, fn (User $user): bool => Rights::allows($user, $right));
        }

        // The output of every artisan command is in CONSOLE_LOCALE (English by default), not in APP_LOCALE.
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $this->app->make(ConsoleLocale::class)->starting($event));

        // A queue worker lives longer than a request: read the rights anew
        // for every job, so a change in the settings reaches it.
        Event::listen(JobProcessing::class, fn () => Rights::clearCache());

        // MCP requests (Claude) per minute and token owner; a project plan is
        // one request, reading a project another.
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by('mcp:'.$request->user()?->getAuthIdentifier()));

        // GraphQL requests per minute, per user (or per IP for guests).
        RateLimiter::for('graphql', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute((int) config('lighthouse.rate_limit_per_minute', 120))
                ->by($user !== null ? 'user:'.$user->getAuthIdentifier() : 'ip:'.$request->ip());
        });
    }
}
