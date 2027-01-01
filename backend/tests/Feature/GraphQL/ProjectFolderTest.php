<?php

namespace Tests\Feature\GraphQL;

use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\ProjectFolderItem;
use App\Models\User;
use App\Services\Deletion;
use App\Services\ProjectFolders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Personal folders for projects (Auftrag 117). */
class ProjectFolderTest extends GraphQLTestCase
{
    private const SAVE = 'mutation ($f: [ProjectFolderInput!]!, $d: [ID!]) { saveProjectFolders(folders: $f, deleteIds: $d) { id name icon } }';

    private const ASSIGN = 'mutation ($p: ID!, $f: ID) { assignProjectToFolder(projectId: $p, folderId: $f) { id folderId } }';

    private function folder(string $as, string $name, ?Project $project = null): ProjectFolder
    {
        return app(ProjectFolders::class)->create($this->users[$as], $name, null, $project);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The people of the test read English messages.
        app()->setLocale('en');
    }

    /** @return list<string> */
    private function names(string $as): array
    {
        return $this->as($as)->gql('{ projectFolders { name } }')->assertJsonMissingPath('errors')->json('data.projectFolders.*.name');
    }

    private function folderId(string $as): ?string
    {
        return $this->as($as)->gql('query ($id: ID!) { project(id: $id) { folderId } }', ['id' => $this->project->id])->assertJsonMissingPath('errors')->json('data.project.folderId');
    }

    public function test_everybody_sees_only_their_own_folders_admins_too(): void
    {
        $folder = $this->folder('member', 'Kunden', $this->project);

        $this->assertSame(['Kunden'], $this->names('member'));
        $this->assertSame((string) $folder->id, $this->folderId('member'));

        foreach (['owner', 'admin'] as $other) {
            $this->assertSame([], $this->names($other));
            $this->assertNull($this->folderId($other));
            $this->as($other)->gql(self::ASSIGN, ['p' => $this->project->id, 'f' => $folder->id])->assertJsonPath('errors.0.extensions.validation.folderId.0', __('folders.unknown'));
            $this->as($other)->gql(self::SAVE, ['f' => [['id' => $folder->id, 'name' => 'Fremd']]])->assertJsonPath('errors.0.extensions.validation', ['folders.0.id' => [__('folders.unknown')]]);
            // Somebody else's id in deleteIds is ignored.
            $this->as($other)->gql(self::SAVE, ['f' => [], 'd' => [$folder->id]])->assertJsonMissingPath('errors');
            $this->assertUnauthorized($this->as($other)->gql('mutation ($id: ID!) { deleteProjectFolder(id: $id) { id } }', ['id' => $folder->id]));
        }
        $this->assertSame('Kunden', $folder->fresh()->name);
    }

    public function test_an_admin_sorts_a_project_without_being_a_member(): void
    {
        $this->assertNull($this->project->roleOf($this->users['admin']));
        $folder = $this->folder('admin', 'Alle');

        $this->as('admin')->gql(self::ASSIGN, ['p' => $this->project->id, 'f' => $folder->id])->assertJsonPath('data.assignProjectToFolder.folderId', (string) $folder->id);
        $this->as('admin')->gql(self::ASSIGN, ['p' => $this->project->id, 'f' => null])->assertJsonPath('data.assignProjectToFolder.folderId', null);
    }

    public function test_a_project_is_in_one_folder_and_a_foreign_project_in_none(): void
    {
        $this->folder('member', 'Eins', $this->project);
        $two = $this->folder('member', 'Zwei');
        $this->as('member')->gql(self::ASSIGN, ['p' => $this->project->id, 'f' => $two->id])->assertJsonMissingPath('errors');
        $this->assertSame((int) $two->id, (int) ProjectFolderItem::query()->sole()->project_folder_id);

        $foreign = Project::factory()->create();
        $this->assertUnauthorized($this->as('member')->gql(self::ASSIGN, ['p' => $foreign->id, 'f' => $two->id]));
        $this->assertUnauthorized($this->as('member')->gql('mutation ($p: ID) { createProjectFolder(name: "Drei", projectId: $p) { id } }', ['p' => $foreign->id]));
        $this->assertSame(['Eins', 'Zwei'], $this->names('member'));
    }

    public function test_a_new_folder_takes_the_project_with_it(): void
    {
        $id = $this->as('member')->gql('mutation ($p: ID) { createProjectFolder(name: " Kunden ", icon: "briefcase", projectId: $p) { id name icon } }', ['p' => $this->project->id])
            ->assertJsonPath('data.createProjectFolder.name', 'Kunden')->assertJsonPath('data.createProjectFolder.icon', 'briefcase')->json('data.createProjectFolder.id');

        $this->assertSame($id, $this->folderId('member'));
    }

    public function test_names_are_checked(): void
    {
        $this->folder('member', 'Kunden');
        $create = fn (string $name) => $this->as('member')->gql('mutation ($n: String!) { createProjectFolder(name: $n) { id } }', ['n' => $name]);

        $create('kUNDEN')->assertJsonPath('errors.0.extensions.validation.name.0', __('folders.name_taken'));
        $create(' x ')->assertJsonPath('errors.0.extensions.validation.name.0', __('folders.name_length'));
        $create(str_repeat('ä', 61))->assertJsonPath('errors.0.extensions.validation.name.0', __('folders.name_length'));
        $create(str_repeat('ä', 60))->assertJsonMissingPath('errors');
        // Another person may use the same name.
        $this->folder('owner', 'Kunden');
    }

    public function test_thirty_folders_are_the_limit(): void
    {
        foreach (range(1, 30) as $number) {
            $this->folder('member', "Ordner {$number}");
        }

        $message = __('folders.limit', ['max' => 30]);
        $this->as('member')->gql('mutation { createProjectFolder(name: "Zu viel") { id } }')->assertJsonPath('errors.0.extensions.validation.name.0', $message);
        $this->as('member')->gql(self::SAVE, ['f' => [['name' => 'Zu viel']]])->assertJsonPath('errors.0.extensions.validation.folders.0', $message);
        $this->assertCount(30, $this->names('member'));
    }

    public function test_managing_saves_names_order_new_and_deleted_folders_in_one_step(): void
    {
        [$a, $b, $c] = [$this->folder('member', 'A-Ordner', $this->project), $this->folder('member', 'B-Ordner'), $this->folder('member', 'C-Ordner')];

        // Two names swap, one folder is new, one goes.
        $this->as('member')->gql(self::SAVE, ['f' => [['id' => $b->id, 'name' => 'C-Ordner', 'icon' => 'star'], ['name' => 'Neu'], ['id' => $c->id, 'name' => 'B-Ordner']], 'd' => [$a->id]])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.saveProjectFolders.0.icon', 'star');

        $this->assertSame(['C-Ordner', 'Neu', 'B-Ordner'], $this->names('member'));
        $this->assertNull($this->folderId('member'), 'The project stays, without a folder.');
        $this->assertNotNull($this->project->fresh());
    }

    public function test_managing_is_all_or_nothing_and_keeps_folders_it_does_not_name(): void
    {
        [$a, $b] = [$this->folder('member', 'A-Ordner'), $this->folder('member', 'B-Ordner')];

        $this->as('member')->gql(self::SAVE, ['f' => [['id' => $b->id, 'name' => 'Anders'], ['name' => 'anders']], 'd' => [$a->id]])
            ->assertJsonPath('errors.0.extensions.validation', ['folders.1.name' => [__('folders.name_taken')]]);
        $this->assertSame(['A-Ordner', 'B-Ordner'], $this->names('member'));

        $this->as('member')->gql(self::SAVE, ['f' => [['id' => $b->id, 'name' => 'a-ordner']]])
            ->assertJsonPath('errors.0.extensions.validation', ['folders.0.name' => [__('folders.name_taken')]]);
        $this->as('member')->gql(self::SAVE, ['f' => [['id' => $b->id, 'name' => 'B-Ordner']]])->assertJsonMissingPath('errors');
        $this->assertSame(['B-Ordner', 'A-Ordner'], $this->names('member'));
    }

    public function test_deleting_a_folder_keeps_its_projects(): void
    {
        $folder = $this->folder('member', 'Kunden', $this->project);

        $this->as('member')->gql('mutation ($id: ID!) { deleteProjectFolder(id: $id) { id } }', ['id' => $folder->id])->assertJsonMissingPath('errors');
        $this->assertSame([], $this->names('member'));
        $this->assertNull($this->folderId('member'));
        $this->assertNotNull($this->project->fresh());
        $this->assertSame(0, ProjectFolderItem::query()->count());
    }

    public function test_trash_and_archive_keep_the_place_purging_and_leaving_remove_it(): void
    {
        $folder = $this->folder('member', 'Kunden', $this->project);
        $this->folder('owner', 'Meine', $this->project);

        $this->as('owner')->gql('mutation ($id: ID!) { archiveProject(id: $id) { id } }', ['id' => $this->project->id])->assertJsonMissingPath('errors');
        $this->as('owner')->gql('mutation ($id: ID!) { unarchiveProject(id: $id) { id } }', ['id' => $this->project->id])->assertJsonMissingPath('errors');
        $deletion = $this->as('owner')->gql('mutation ($id: ID!) { deleteProject(id: $id) { deletionId } }', ['id' => $this->project->id])->json('data.deleteProject.deletionId');
        $this->as('owner')->gql('mutation ($id: ID!) { restoreFromTrash(deletionId: $id) { id } }', ['id' => $deletion])->assertJsonMissingPath('errors');
        $this->assertSame((string) $folder->id, $this->folderId('member'));

        $this->as('owner')->gql('mutation ($p: ID!, $u: ID!) { removeProjectMember(projectId: $p, userId: $u) { id } }', ['p' => $this->project->id, 'u' => $this->users['member']->id])->assertJsonMissingPath('errors');
        $this->assertSame([$this->users['owner']->id], ProjectFolderItem::query()->pluck('user_id')->all());

        $deletion = $this->as('owner')->gql('mutation ($id: ID!) { deleteProject(id: $id) { deletionId } }', ['id' => $this->project->id])->json('data.deleteProject.deletionId');
        app(Deletion::class)->purge($deletion);
        $this->assertSame(0, ProjectFolderItem::query()->count());
        $this->assertSame(['Kunden'], $this->names('member'));
    }

    public function test_agents_have_no_folders(): void
    {
        // Agent accounts do not get into the web API at all; the policy says no as well.
        $agent = User::factory()->agent()->create();

        $this->assertFalse(Gate::forUser($agent)->allows('create', ProjectFolder::class));
        $this->assertTrue(Gate::forUser($this->users['member'])->allows('create', ProjectFolder::class));
    }

    public function test_the_folders_of_many_projects_cost_one_query(): void
    {
        $folder = $this->folder('admin', 'Viele');
        Project::factory()->count(5)->create()->each(fn (Project $project) => app(ProjectFolders::class)->assign($this->users['admin'], $project, $folder->id));

        DB::enableQueryLog();
        $ids = $this->as('admin')->gql('{ projects { id folderId } }')->assertJsonMissingPath('errors')->json('data.projects.*.folderId');
        $this->assertCount(5, array_filter($ids));
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'project_folder_items')));
    }

    public function test_deleting_the_person_removes_the_folders(): void
    {
        $user = User::factory()->create();
        app(ProjectFolders::class)->create($user, 'Weg', null, $this->project);
        $user->delete();

        $this->assertSame(0, ProjectFolder::query()->count() + ProjectFolderItem::query()->count());
    }
}
