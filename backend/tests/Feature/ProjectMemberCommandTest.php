<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ProjectMemberCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Olga Owner', 'email' => 'olga@example.com', 'role' => 'mitglied', 'approved_at' => now()]);
        $this->project = Project::factory()->withMember($this->owner, ProjectRole::OWNER)->create(['name' => 'Spielprojekt']);
    }

    private function tina(): User
    {
        return User::factory()->create(['name' => 'Tina Test', 'email' => 'tina@example.com', 'role' => 'mitglied', 'approved_at' => now()]);
    }

    private function roleOf(User $user): ?string
    {
        return $this->project->fresh()->roleOf($user)?->key;
    }

    public function test_without_a_person_it_lists_the_members(): void
    {
        $this->artisan('app:project-member', ['project' => 'spielprojekt'])
            ->expectsOutputToContain('olga@example.com')
            ->assertSuccessful();
    }

    public function test_it_adds_a_person_by_name_or_id_changes_the_role_and_removes_them_without_a_terminal(): void
    {
        Log::spy();
        $tina = $this->tina();

        $this->artisan('app:project-member', ['project' => 'Spielprojekt', 'user' => 'tina@example.com', 'role' => 'member', '--no-interaction' => true])->assertSuccessful();
        $this->assertSame('member', $this->roleOf($tina));

        $this->artisan('app:project-member', ['project' => (string) $this->project->id, 'user' => (string) $tina->id, 'role' => 'guest', '--no-interaction' => true])->assertSuccessful();
        $this->assertSame('guest', $this->roleOf($tina));

        $this->artisan('app:project-member', ['project' => 'Spielprojekt', 'user' => 'tina@example.com', '--remove' => true, '--no-interaction' => true])->assertSuccessful();
        $this->assertNull($this->roleOf($tina));

        Log::shouldHaveReceived('warning')->times(3);
    }

    public function test_without_a_role_it_asks_for_one(): void
    {
        $tina = $this->tina();

        $this->artisan('app:project-member', ['project' => (string) $this->project->id, 'user' => 'tina@example.com'])
            ->expectsChoice(__('console.project_member.choose', ['name' => 'Tina Test', 'project' => 'Spielprojekt']), 'manager', collect(Role::ofScope(Role::SCOPE_PROJECT))->pluck('key')->all())
            ->assertSuccessful();

        $this->assertSame('manager', $this->roleOf($tina));
        $this->artisan('app:project-member', ['project' => (string) $this->project->id, 'user' => 'tina@example.com', '--no-interaction' => true, '--remove' => false])->assertFailed();
    }

    public function test_removing_a_person_unassigns_their_tasks_like_in_the_app(): void
    {
        $tina = $this->tina();
        $this->project->members()->attach($tina, ['role_id' => Role::idOf(Role::SCOPE_PROJECT, ProjectRole::MEMBER)]);
        $task = Task::factory()->for(Todo::factory()->for(Milestone::factory()->for($this->project)->create())->create())->create(['assigned_user_id' => $tina->id]);

        $this->artisan('app:project-member', ['project' => (string) $this->project->id, 'user' => (string) $tina->id, '--remove' => true])->assertSuccessful();

        $this->assertNull($task->fresh()->assigned_user_id);
    }

    public function test_the_refusals_change_nothing(): void
    {
        $tina = $this->tina();
        $agent = User::factory()->create(['email' => 'bot@agent.invalid', 'is_agent' => true, 'approved_at' => now()]);
        Project::factory()->create(['name' => 'Doppelt']);
        Project::factory()->create(['name' => 'doppelt']);

        $cases = [
            'unknown project' => ['project' => 'Gibt es nicht', 'user' => 'tina@example.com', 'role' => 'member'],
            'ambiguous project' => ['project' => 'Doppelt', 'user' => 'tina@example.com', 'role' => 'member'],
            'unknown person' => ['project' => 'Spielprojekt', 'user' => 'niemand@example.com', 'role' => 'member'],
            'unknown role' => ['project' => 'Spielprojekt', 'user' => 'tina@example.com', 'role' => 'gibtsnicht'],
            'person as agent' => ['project' => 'Spielprojekt', 'user' => 'tina@example.com', 'role' => 'agent'],
            'agent as member' => ['project' => 'Spielprojekt', 'user' => 'bot@agent.invalid', 'role' => 'member'],
            'last owner demoted' => ['project' => 'Spielprojekt', 'user' => 'olga@example.com', 'role' => 'member'],
            'last owner removed' => ['project' => 'Spielprojekt', 'user' => 'olga@example.com', '--remove' => true],
        ];

        foreach ($cases as $label => $arguments) {
            $this->artisan('app:project-member', $arguments + ['--no-interaction' => true])->assertFailed();
        }

        $this->assertNull($this->roleOf($tina));
        $this->assertNull($this->roleOf($agent));
        $this->assertSame('owner', $this->roleOf($this->owner));
    }
}
