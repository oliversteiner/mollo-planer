<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanerUserCommandTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::factory()->create(['name' => 'Anna Keller', 'email' => 'anna@example.com', ...$attributes]);
    }

    /** @return array<string, string> */
    private function actions(): array
    {
        return [
            'status' => __('console.planer_user.actions.status'),
            'role' => __('console.planer_user.actions.role'),
            'password' => __('console.planer_user.actions.password'),
            'email' => __('console.planer_user.actions.email'),
            'approve' => __('console.planer_user.actions.approve'),
            'two_factor' => __('console.planer_user.actions.two_factor'),
            'project' => __('console.planer_user.actions.project'),
            'delete' => __('console.planer_user.actions.delete'),
            'deactivate' => __('console.planer_user.actions.deactivate'),
            'back' => __('console.planer_user.back'),
        ];
    }

    public function test_the_menu_refuses_without_a_terminal_and_changes_nothing(): void
    {
        $user = $this->user(['role' => 'mitglied']);

        $this->artisan('planer:user', ['--no-interaction' => true])->assertFailed();

        $this->assertSame('mitglied', $user->fresh()->role->key);
    }

    public function test_the_menu_lists_the_users_and_marks_the_admins(): void
    {
        $admin = $this->user(['role' => 'admin', 'approved_at' => now()]);
        $bruno = $this->user(['email' => 'bruno@example.com', 'name' => 'Bruno Weber', 'role' => 'mitglied', 'approved_at' => now()]);

        $this->artisan('planer:user')
            ->expectsOutputToContain('anna@example.com')
            ->expectsOutputToContain('bruno@example.com')
            ->expectsChoice(__('console.planer_user.choose'), 'quit', [
                (string) $admin->id => 'Anna Keller <anna@example.com> ('.__('console.planer_user.admin').')',
                (string) $bruno->id => 'Bruno Weber <bruno@example.com>',
                'new' => __('console.planer_user.new'),
                'quit' => __('console.planer_user.quit'),
            ])
            ->assertSuccessful();
    }

    public function test_the_status_of_a_user_is_shown_and_nothing_is_written(): void
    {
        $user = $this->user(['role' => 'admin', 'approved_at' => now()]);
        $label = 'Anna Keller <anna@example.com> ('.__('console.planer_user.admin').')';

        $this->artisan('planer:user')
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, [
                (string) $user->id => $label,
                'new' => __('console.planer_user.new'),
                'quit' => __('console.planer_user.quit'),
            ])
            ->expectsChoice(__('console.planer_user.action', ['name' => 'Anna Keller']), 'status', $this->actions())
            ->expectsOutputToContain('anna@example.com')
            ->expectsChoice(__('console.planer_user.choose'), 'quit', [
                (string) $user->id => $label,
                'new' => __('console.planer_user.new'),
                'quit' => __('console.planer_user.quit'),
            ])
            ->assertSuccessful();

        $this->assertSame('admin', $user->fresh()->role->key);
    }

    public function test_the_menu_deactivates_shows_since_when_and_reactivates(): void
    {
        $user = $this->user(['approved_at' => now()]);
        $list = [(string) $user->id => 'Anna Keller <anna@example.com>', 'new' => __('console.planer_user.new'), 'quit' => __('console.planer_user.quit')];
        $deactivated = $this->actions();
        unset($deactivated['deactivate'], $deactivated['back']);
        $deactivated += ['reactivate' => __('console.planer_user.actions.reactivate'), 'back' => __('console.planer_user.back')];
        $what = __('console.planer_user.action', ['name' => 'Anna Keller']);
        $names = ['name' => 'Anna Keller', 'email' => 'anna@example.com'];

        $this->artisan('planer:user')
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, $list)
            ->expectsChoice($what, 'deactivate', $this->actions())
            ->expectsConfirmation(__('console.user_deactivate.confirm', $names), 'yes')
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, $list)
            ->expectsChoice($what, 'status', $deactivated)
            ->expectsOutputToContain(__('console.planer_user.deactivated_since'))
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, $list)
            ->expectsChoice($what, 'reactivate', $deactivated)
            ->expectsConfirmation(__('console.user_deactivate.confirm_reactivate', $names), 'yes')
            ->expectsChoice(__('console.planer_user.choose'), 'quit', $list)
            ->assertSuccessful();

        $this->assertFalse($user->fresh()->isDeactivated());
    }

    public function test_the_email_change_runs_the_user_email_command(): void
    {
        $user = $this->user(['approved_at' => now()]);

        $this->artisan('planer:user')
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, [
                (string) $user->id => 'Anna Keller <anna@example.com>',
                'new' => __('console.planer_user.new'),
                'quit' => __('console.planer_user.quit'),
            ])
            ->expectsChoice(__('console.planer_user.action', ['name' => 'Anna Keller']), 'email', $this->actions())
            ->expectsChoice(__('console.planer_user.verification', ['email' => 'anna@example.com']), 'keep', [
                'keep' => __('console.planer_user.verification_keep'),
                'verified' => __('console.planer_user.verification_verified'),
                'unverified' => __('console.planer_user.verification_unverified'),
            ])
            ->expectsQuestion(__('console.planer_user.new_email'), 'neu@example.com')
            ->expectsConfirmation(__('console.user_email.confirm', ['name' => 'Anna Keller']), 'yes')
            ->expectsChoice(__('console.planer_user.choose'), 'quit', [
                (string) $user->id => 'Anna Keller <neu@example.com>',
                'new' => __('console.planer_user.new'),
                'quit' => __('console.planer_user.quit'),
            ])
            ->assertSuccessful();

        $this->assertSame('neu@example.com', $user->fresh()->email);
    }

    public function test_the_menu_makes_a_new_account_with_the_create_user_command(): void
    {
        $user = $this->user(['approved_at' => now()]);
        $list = [(string) $user->id => 'Anna Keller <anna@example.com>', 'new' => __('console.planer_user.new'), 'quit' => __('console.planer_user.quit')];
        $roles = collect(Role::ofScope(Role::SCOPE_SYSTEM))->mapWithKeys(fn (Role $role): array => [$role->key => $role->name()])->all();

        $this->artisan('planer:user')
            ->expectsChoice(__('console.planer_user.choose'), 'new', $list)
            ->expectsQuestion(__('console.create_user.name'), 'Tina Test')
            ->expectsQuestion(__('console.create_user.email'), 'tina@example.com')
            ->expectsChoice(__('console.planer_user.new_role'), 'lesend', $roles)
            ->expectsChoice(__('console.planer_user.new_how'), 'verified', [
                'invite' => __('console.planer_user.new_invite'),
                'verified' => __('console.planer_user.new_verified'),
                'password' => __('console.planer_user.new_password'),
            ])
            ->expectsQuestion(__('console.create_user.password'), 'correct-horse-battery-staple')
            ->expectsQuestion(__('console.create_user.password_confirmation'), 'correct-horse-battery-staple')
            ->expectsChoice(__('console.planer_user.choose'), 'quit', [(string) $user->id => 'Anna Keller <anna@example.com>', (string) ($user->id + 1) => 'Tina Test <tina@example.com>', 'new' => __('console.planer_user.new'), 'quit' => __('console.planer_user.quit')])
            ->assertSuccessful();

        $tina = User::where('email', 'tina@example.com')->firstOrFail();
        $this->assertSame('lesend', $tina->role?->key);
        $this->assertNotNull($tina->approved_at);
    }

    public function test_the_menu_assigns_to_a_project_and_deletes_through_the_commands(): void
    {
        $this->user(['approved_at' => now(), 'role' => 'admin', 'email' => 'admin@example.com', 'name' => 'Ada Admin']);
        $user = $this->user(['approved_at' => now(), 'role' => 'mitglied']);
        $project = Project::factory()->create(['name' => 'Spielprojekt']);
        $label = fn (): array => User::query()->orderBy('name')->orderBy('id')->get()
            ->mapWithKeys(fn (User $one): array => [(string) $one->id => $one->name.' <'.$one->email.'>'.($one->role?->key === 'admin' ? ' ('.__('console.planer_user.admin').')' : '')])
            ->put('new', __('console.planer_user.new'))->put('quit', __('console.planer_user.quit'))->all();

        $this->artisan('planer:user')
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, $label())
            ->expectsChoice(__('console.planer_user.action', ['name' => 'Anna Keller']), 'project', $this->actions())
            ->expectsChoice(__('console.planer_user.project_choose'), (string) $project->id, [(string) $project->id => 'Spielprojekt (#'.$project->id.')'])
            ->expectsChoice(__('console.planer_user.project_mode', ['name' => 'Anna Keller']), 'set', ['set' => __('console.planer_user.project_set'), 'remove' => __('console.planer_user.project_remove')])
            ->expectsChoice(__('console.project_member.choose', ['name' => 'Anna Keller', 'project' => 'Spielprojekt']), 'member', collect(Role::ofScope(Role::SCOPE_PROJECT))->pluck('key')->all())
            ->expectsChoice(__('console.planer_user.choose'), (string) $user->id, $label())
            ->expectsChoice(__('console.planer_user.action', ['name' => 'Anna Keller']), 'delete', $this->actions())
            ->expectsQuestion(__('console.user_delete.confirm', ['email' => 'anna@example.com']), 'anna@example.com')
            ->expectsChoice(__('console.planer_user.choose'), 'quit', User::query()->orderBy('name')->get()->mapWithKeys(fn (User $one): array => [(string) $one->id => $one->name.' <'.$one->email.'>'.($one->role?->key === 'admin' ? ' ('.__('console.planer_user.admin').')' : '')])->filter(fn ($v, $k) => (int) $k !== $user->id)->put('new', __('console.planer_user.new'))->put('quit', __('console.planer_user.quit'))->all())
            ->assertSuccessful();

        $this->assertNull(User::find($user->id));
    }
}
