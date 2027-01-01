<?php

namespace Tests\Feature\GraphQL;

use App\Core\Rights\CoreRight;
use App\Http\Middleware\EnsureStrongAuthentication;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\TaskCommented;
use App\Planer\Import;
use App\Planer\ImportMode;
use App\Services\ProjectMembership;
use App\Services\UserDeactivation;
use App\Support\McpTokens;
use App\Support\Rights;
use App\Support\StrongAuthentication;
use Closure;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Passport\ClientRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;

/**
 * Deactivating and reactivating a person (Auftrag 111): who may, who may not be deactivated, and that afterwards no way
 * leads in any more.
 */
class UserDeactivationTest extends GraphQLTestCase
{
    private const PASSWORD = 'a-Long-Passw0rd-for-tests!';

    private const DEACTIVATE = 'mutation ($id: ID!) { deactivateUser(userId: $id) { id isActive deactivatedAt } }';

    private const REACTIVATE = 'mutation ($id: ID!) { reactivateUser(userId: $id) { id isActive deactivatedAt } }';

    /** A strong session and a password confirmed a moment ago. */
    private function confirmed(string $name): static
    {
        return $this->as($name)->withSession([
            StrongAuthentication::SESSION_KEY => (string) $this->users[$name]->id,
            'auth.password_confirmed_at' => time(),
        ]);
    }

    private function person(array $attributes = []): User
    {
        return User::factory()->create(['email' => 'tina@example.com', 'password' => self::PASSWORD, ...$attributes]);
    }

    private function deactivated(array $attributes = []): User
    {
        $user = $this->person($attributes);
        $user->forceFill(['deactivated_at' => now()])->save();

        return $user;
    }

    private function login(string $email, string $password = self::PASSWORD): TestResponse
    {
        return $this->withHeader('Origin', 'http://localhost:3000')->postJson('/login', ['email' => $email, 'password' => $password]);
    }

    private function refusal(TestResponse $response, string $code): void
    {
        $response->assertJsonPath('errors.0.extensions.code', $code)->assertJsonPath('errors.0.extensions.refusal', true);
    }

    // ─── Who may, and the limits ─────────────────────────────────

    /** @return array<string, array{string}> */
    public static function mutations(): array
    {
        return ['deactivateUser' => [self::DEACTIVATE], 'reactivateUser' => [self::REACTIVATE]];
    }

    #[DataProvider('mutations')]
    public function test_the_right_and_a_recent_password_are_needed(string $mutation): void
    {
        $member = $this->users['member'];
        $member->forceFill(['deactivated_at' => $before = $mutation === self::REACTIVATE ? now()->startOfSecond() : null])->save();

        foreach (['owner', 'projektleitung', 'koordination'] as $name) {
            $this->assertUnauthorized($this->confirmed($name)->gql($mutation, ['id' => $member->id]));
        }

        // The framework keeps the session of the test: take the confirmation away again.
        $this->as('admin')->withSession(['auth.password_confirmed_at' => 0])
            ->gql($mutation, ['id' => $member->id])->assertGraphQLValidationKeys(['password']);

        $this->assertEquals($before, $member->fresh()->deactivated_at);
    }

    public function test_deactivate_and_reactivate(): void
    {
        $member = $this->users['member'];

        $this->confirmed('admin')->gql(self::DEACTIVATE, ['id' => $member->id])
            ->assertJsonPath('data.deactivateUser.isActive', false)
            ->assertJsonPath('data.deactivateUser.id', (string) $member->id);
        $since = $member->fresh()->deactivated_at;
        $this->assertNotNull($since);

        // Twice keeps the first date.
        $this->travel(1)->hours();
        $this->confirmed('admin')->gql(self::DEACTIVATE, ['id' => $member->id])->assertJsonPath('data.deactivateUser.isActive', false);
        $this->assertEquals($since, $member->fresh()->deactivated_at);

        $this->confirmed('admin')->gql(self::REACTIVATE, ['id' => $member->id])
            ->assertJsonPath('data.reactivateUser.isActive', true)
            ->assertJsonPath('data.reactivateUser.deactivatedAt', null);
        $this->assertNull($member->fresh()->deactivated_at);
    }

    public function test_nobody_deactivates_themselves(): void
    {
        User::factory()->admin()->create();

        $this->refusal($this->confirmed('admin')->gql(self::DEACTIVATE, ['id' => $this->users['admin']->id]), 'OWN_ACCOUNT');
        $this->assertFalse($this->users['admin']->fresh()->isDeactivated());
    }

    public function test_an_agent_is_refused(): void
    {
        $agent = User::factory()->agent()->create();

        $this->refusal($this->confirmed('admin')->gql(self::DEACTIVATE, ['id' => $agent->id]), 'AGENT_ACCOUNT');
        $this->assertFalse($agent->fresh()->isDeactivated());

        $agent->forceFill(['deactivated_at' => now()])->save();
        $this->refusal($this->confirmed('admin')->gql(self::REACTIVATE, ['id' => $agent->id]), 'AGENT_ACCOUNT');
        $this->assertTrue($agent->fresh()->isDeactivated());
    }

    public function test_a_deactivated_admin_does_not_count_as_the_one_who_is_left(): void
    {
        $second = User::factory()->admin()->create();
        $this->assertSame(1, Rights::countUsersWith(CoreRight::USERS_MANAGE, $second));

        $this->confirmed('admin')->gql(self::DEACTIVATE, ['id' => $second->id])->assertJsonPath('data.deactivateUser.isActive', false);

        $admin = $this->users['admin'];
        $this->assertSame(0, Rights::countUsersWith(CoreRight::USERS_MANAGE, $admin));
        $this->assertFalse($second->fresh()->can('delete', $admin), 'the last active admin is not deleted');
        $this->assertFalse($admin->can('update', [$admin, ['role' => 'mitglied']]), 'and keeps the role');
        // The deactivated one may go: an active admin is left.
        $this->assertTrue($admin->can('delete', $second));
    }

    public function test_the_last_holder_of_a_protected_right_stays(): void
    {
        // The acting person may manage users, but not roles: the admin is the only one left who may.
        $role = Role::byKey(Role::SCOPE_SYSTEM, 'projektleitung');
        $function = DB::table('functions')->insertGetId(['scope' => 'system', 'key' => 'only-users', 'names' => '{"de":"Nur Nutzer","en":"Only users"}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('function_rights')->insert(['function_id' => $function, 'right' => CoreRight::USERS_MANAGE->value]);
        DB::table('role_functions')->insert(['role_id' => $role->id, 'function_id' => $function]);
        Rights::clearCache();
        $this->assertTrue(Rights::allows($this->users['projektleitung'], CoreRight::USERS_MANAGE));

        $this->refusal($this->confirmed('projektleitung')->gql(self::DEACTIVATE, ['id' => $this->users['admin']->id]), 'LAST_ADMIN');
        $this->assertFalse($this->users['admin']->fresh()->isDeactivated());

        User::factory()->admin()->create();
        $this->confirmed('projektleitung')->gql(self::DEACTIVATE, ['id' => $this->users['admin']->id])->assertJsonPath('data.deactivateUser.isActive', false);
    }

    // ─── What ends ───────────────────────────────────────────────

    public function test_everything_that_is_signed_in_ends_and_the_rest_stays(): void
    {
        config(['session.driver' => 'database']);
        Log::spy();
        $member = $this->users['member'];
        $other = $this->users['owner'];
        $member->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();

        foreach ([$member, $other] as $user) {
            DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
            McpTokens::create($user, 'Claude');
            Password::broker()->createToken($user);
            $client = (string) Str::uuid();
            DB::table('oauth_access_tokens')->insert(['id' => $token = Str::random(80), 'user_id' => $user->id, 'client_id' => $client, 'revoked' => false]);
            DB::table('oauth_refresh_tokens')->insert(['id' => Str::random(80), 'access_token_id' => $token, 'revoked' => false]);
            DB::table('oauth_auth_codes')->insert(['id' => Str::random(80), 'user_id' => $user->id, 'client_id' => $client, 'revoked' => false]);
        }
        DB::table('passkeys')->insert(['user_id' => $member->id, 'name' => 'Mac', 'credential_id' => 'abc', 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->task->forceFill(['assigned_user_id' => $member->id])->save();
        $remember = $member->remember_token;

        $this->confirmed('admin')->gql(self::DEACTIVATE, ['id' => $member->id])->assertJsonPath('data.deactivateUser.isActive', false);

        $state = fn (User $user): array => [
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->count(),
            'tokens' => $user->tokens()->count(),
            'links' => DB::table('password_reset_tokens')->where('email', $user->email)->count(),
            'access' => DB::table('oauth_access_tokens')->where('user_id', $user->id)->where('revoked', false)->count(),
            'refresh' => DB::table('oauth_refresh_tokens')->where('revoked', false)->whereIn('access_token_id', DB::table('oauth_access_tokens')->where('user_id', $user->id)->select('id'))->count(),
            'codes' => DB::table('oauth_auth_codes')->where('user_id', $user->id)->where('revoked', false)->count(),
        ];
        $this->assertSame(array_fill_keys(['sessions', 'tokens', 'links', 'access', 'refresh', 'codes'], 0), $state($member));
        $this->assertSame(array_fill_keys(['sessions', 'tokens', 'links', 'access', 'refresh', 'codes'], 1), $state($other), 'nobody else is touched');

        $fresh = $member->fresh();
        $this->assertNotSame($remember, $fresh->remember_token);
        $this->assertSame(1, $fresh->passkeys()->count());
        $this->assertNotNull($fresh->two_factor_confirmed_at);
        $this->assertNotNull($this->project->roleIdOf($fresh));
        $this->assertSame($member->id, $this->task->fresh()->assigned_user_id);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => $message === 'Person deactivated.'
            && $context['by'] === (string) $this->users['admin']->id && $context['user_id'] === $member->id && ! str_contains((string) json_encode($context), $member->email))->once();
    }

    // ─── No way in ───────────────────────────────────────────────

    public function test_the_password_login_answers_like_a_wrong_password_and_works_again_afterwards(): void
    {
        $user = $this->deactivated();

        $wrong = $this->login($user->email, 'wrong-password')->assertUnprocessable();
        $refused = $this->login($user->email)->assertUnprocessable();

        $this->assertSame($wrong->getContent(), $refused->getContent());
        $this->assertGuest('web');

        $user->forceFill(['deactivated_at' => null])->save();
        $this->login($user->email)->assertOk();
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_with_a_second_factor_the_code_is_not_even_asked_for(): void
    {
        [$user, $secret] = $this->withTwoFactor();
        $wrong = $this->login($user->email, 'wrong-password')->assertUnprocessable();

        $user->forceFill(['deactivated_at' => now()])->save();
        $this->assertSame($wrong->getContent(), $this->login($user->email)->assertUnprocessable()->getContent());
        $this->assertNull(session('login.id'));

        // Reactivated: the factor is still the one from before.
        $user->forceFill(['deactivated_at' => null])->save();
        $this->login($user->email)->assertOk()->assertJsonPath('two_factor', true);
        $this->postJson('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertNoContent();
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_deactivated_between_password_and_code(): void
    {
        [$user, $secret] = $this->withTwoFactor();
        $this->login($user->email)->assertJsonPath('two_factor', true);

        $user->forceFill(['deactivated_at' => now()])->save();

        $this->postJson('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertUnprocessable();
        $this->assertGuest('web');
    }

    public function test_no_session_by_any_other_way_such_as_a_passkey(): void
    {
        $user = $this->deactivated();

        try {
            // The passkey login verifies the key and ends here.
            Auth::guard('web')->login($user);
            $this->fail('A session of a deactivated person was started.');
        } catch (ValidationException) {
            $this->assertGuest('web');
        }

        $user->forceFill(['deactivated_at' => null])->save();
        Auth::guard('web')->login($user);
        $this->assertAuthenticatedAs($user, 'web');
    }

    /** A token that a request at the moment of the deactivation left behind (the date is set, nothing is revoked). */
    public function test_an_oauth_token_that_is_left_opens_nothing_and_does_not_come_back(): void
    {
        $user = $this->person();
        [$info, $refresh] = $this->signedInToAnApplication($user);

        $info()->assertOk()->assertJsonPath('sub', (string) $user->id);

        $user->forceFill(['deactivated_at' => now()])->save();
        $info()->assertUnauthorized();
        $refresh()->assertStatus(400)->assertJsonMissingPath('access_token');

        app(UserDeactivation::class)->reactivate($user->fresh());
        $info()->assertUnauthorized();
        $refresh()->assertStatus(400);
    }

    /** Auftrag 173 C: whoever holds a lost device is out of the applications too. */
    public function test_an_admin_who_resets_the_second_factor_ends_the_oauth_logins_of_this_person(): void
    {
        $user = $this->person();
        [$info, $refresh] = $this->signedInToAnApplication($user);
        $info()->assertOk()->assertJsonPath('sub', (string) $user->id);

        // The request of the application made its guard the default.
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->withoutToken()->confirmed('admin')->gql('mutation ($id: ID!) { resetUserTwoFactor(id: $id) { id } }', ['id' => $user->id])
            ->assertJsonPath('data.resetUserTwoFactor.id', (string) $user->id);

        $info()->assertUnauthorized();
        $refresh()->assertStatus(400)->assertJsonMissingPath('access_token');
    }

    public function test_a_deactivated_person_gets_no_new_project_and_the_refusal_names_no_stranger(): void
    {
        $stranger = $this->deactivated(['name' => 'Eva Fremd']);

        $this->as('owner')->gql('mutation ($p: ID!, $u: ID!) { setProjectMember(projectId: $p, userId: $u, role: "guest") { id } }', ['p' => $this->project->id, 'u' => $stranger->id])
            ->assertGraphQLValidationKeys(['userId']);
        $this->assertDatabaseMissing('project_user', ['user_id' => $stranger->id]);

        $message = null;
        try {
            app(ProjectMembership::class)->ensureMember($this->users['member'], $this->project, $stranger->id, 'assigneeId');
        } catch (ValidationException $refusal) {
            $message = $refusal->errors()['assigneeId'][0];
        }
        $this->assertSame(__('projects.assignee_not_member'), $message);
    }

    public function test_a_session_that_is_left_ends_with_the_next_request(): void
    {
        $this->as('member')->gql('{ me { id } }')->assertJsonPath('data.me.id', (string) $this->users['member']->id);
        $this->users['member']->forceFill(['deactivated_at' => now()])->save();

        $this->gql('{ me { id } }')->assertUnauthorized()->assertJsonPath('errors.0.message', 'Unauthenticated.');
        $this->assertNull(session(StrongAuthentication::SESSION_KEY));
        $this->assertGuest('web');
    }

    public function test_a_session_that_is_left_is_a_guest_on_the_account_routes(): void
    {
        $this->as('member');
        $this->users['member']->forceFill(['deactivated_at' => now()])->save();

        $this->getJson('/user/confirmed-password-status')->assertUnauthorized();
        $this->assertGuest('web');
    }

    public function test_an_active_person_with_an_unfinished_account_still_gets_the_gates_of_before(): void
    {
        $this->actingAs($this->person())->gql('{ me { id } }')->assertForbidden()
            ->assertJsonPath('errors.0.extensions.code', EnsureStrongAuthentication::CODE_SETUP_REQUIRED);
    }

    public function test_forgot_password_answers_the_same_and_sends_nothing(): void
    {
        Notification::fake();
        $user = $this->deactivated();
        $active = $this->users['owner'];

        $refused = $this->postJson('/forgot-password', ['email' => $user->email])->assertOk();
        $sent = $this->postJson('/forgot-password', ['email' => $active->email])->assertOk();

        $this->assertSame($sent->getContent(), $refused->getContent());
        Notification::assertNotSentTo($user, ResetPasswordNotification::class);
        Notification::assertSentTo($active, ResetPasswordNotification::class);
    }

    public function test_an_old_reset_link_and_an_invitation_set_no_password(): void
    {
        $user = $this->deactivated();
        $hash = $user->password;
        $input = ['email' => $user->email, 'password' => 'Another-Passw0rd-9!', 'password_confirmation' => 'Another-Passw0rd-9!'];

        $this->postJson('/reset-password', ['token' => Password::broker()->createToken($user)] + $input)->assertUnprocessable();
        $this->postJson('/invitation', ['token' => Password::broker('invitations')->createToken($user)] + $input)->assertUnprocessable();

        $this->assertSame($hash, $user->fresh()->password);
    }

    // ─── Mails and tasks ─────────────────────────────────────────

    public function test_no_notification_reaches_a_deactivated_person(): void
    {
        Mail::fake();
        config(['mail.default' => 'array']);
        $sent = [];
        app('events')->listen(NotificationSent::class, function ($event) use (&$sent): void {
            $sent[] = $event->notifiable->getKey();
        });

        $user = $this->deactivated();
        $active = $this->users['owner'];
        $user->notifyNow(new AccountApproved);
        $active->notifyNow(new AccountApproved);

        $this->assertSame([$active->getKey()], array_values(array_unique($sent)));
    }

    public function test_a_comment_sends_no_mail_to_a_deactivated_assignee(): void
    {
        Notification::fake();
        $member = $this->users['member'];
        $this->task->forceFill(['assigned_user_id' => $member->id])->save();
        $member->forceFill(['deactivated_at' => now()])->save();

        $this->as('owner')->gql('mutation ($in: AddCommentInput!) { addComment(input: $in) { id } }', ['in' => ['taskId' => $this->task->id, 'body' => $this->doc('Hallo')]])
            ->assertGraphQLErrorFree();

        Notification::assertNotSentTo($member, TaskCommented::class);
    }

    public function test_a_deactivated_member_gets_no_new_task_and_keeps_the_old_one(): void
    {
        $member = $this->users['member'];
        $member->forceFill(['deactivated_at' => now()])->save();
        $assign = 'mutation ($id: ID!, $u: ID!) { assignTask(id: $id, assigneeId: $u) { id } }';

        $this->as('owner')->gql($assign, ['id' => $this->task->id, 'u' => $member->id])->assertGraphQLValidationKeys(['assigneeId']);
        $this->as('owner')->gql('mutation ($t: ID!, $u: ID!) { createTask(input: {todoId: $t, title: "Neu", assigneeId: $u}) { id } }', ['t' => $this->todo->id, 'u' => $member->id])
            ->assertGraphQLValidationKeys(['input.assigneeId']);
        $this->assertNull($this->task->fresh()->assigned_user_id);

        $this->task->forceFill(['assigned_user_id' => $member->id])->save();
        $this->as('owner')->gql($assign, ['id' => $this->task->id, 'u' => $member->id])->assertGraphQLErrorFree();
        $this->assertSame($member->id, $this->task->fresh()->assigned_user_id);
    }

    public function test_an_import_warns_about_a_new_assignment_and_keeps_an_old_one(): void
    {
        $member = $this->users['member'];
        $member->forceFill(['deactivated_at' => now()])->save();
        $import = app(Import::class);
        $document = fn (): array => ['format' => 'planer-v2', 'revision' => $this->project->fresh()->revision ?? 0, 'milestones' => [[
            'id' => 'm-'.$this->milestone->id, 'todos' => [['id' => 't-'.$this->todo->id, 'tasks' => [['id' => 'k-'.$this->task->id, 'assigneeEmail' => $member->email]]]],
        ]]];

        $result = $import->run($this->project, $document(), ImportMode::Partial, false, false, $this->users['owner']);
        $this->assertSame([], $result->errors);
        $this->assertSame(__('planer.import.assignee_deactivated_warning', ['email' => $member->email]), $result->warnings[0]['message']);
        $this->assertNull($this->task->fresh()->assigned_user_id);

        $this->task->forceFill(['assigned_user_id' => $member->id])->save();
        $result = app(Import::class)->run($this->project, $document(), ImportMode::Partial, false, false, $this->users['owner']);
        $this->assertSame([], $result->warnings);
        $this->assertSame($member->id, $this->task->fresh()->assigned_user_id);
    }

    public function test_nobody_can_choose_a_deactivated_person_for_a_project(): void
    {
        $stranger = $this->users['stranger'];
        $stranger->forceFill(['deactivated_at' => now()])->save();

        $ids = $this->as('owner')->gql('query ($p: ID!) { memberCandidates(projectId: $p) { id } }', ['p' => $this->project->id])->json('data.memberCandidates.*.id');
        $this->assertContains((string) $this->users['member']->id, $ids);
        $this->assertNotContains((string) $stranger->id, $ids);

        $before = Project::query()->count();
        $this->as('admin')->gql('mutation ($u: ID!) { createProject(input: {name: "Neu", members: [{userId: $u, role: "member"}]}) { id } }', ['u' => $stranger->id])
            ->assertGraphQLValidationKeys(['input.members.0.userId']);
        $this->assertSame($before, Project::query()->count());
    }

    public function test_the_date_is_for_admins_the_state_for_everyone_in_the_project(): void
    {
        $this->users['member']->forceFill(['deactivated_at' => now()])->save();
        $query = 'query ($p: ID!) { project(id: $p) { members { user { id isActive deactivatedAt } } } }';
        $find = fn (string $viewer): array => collect($this->as($viewer)->gql($query, ['p' => $this->project->id])->json('data.project.members.*.user'))->firstWhere('id', (string) $this->users['member']->id);

        $this->assertFalse($find('owner')['isActive']);
        $this->assertNull($find('owner')['deactivatedAt']);
        $this->assertNotNull($find('admin')['deactivatedAt']);
    }

    /**
     * Signs the person in to an application through the OAuth server.
     *
     * @return array{Closure(): TestResponse, Closure(): TestResponse} asks who it is with the access token; uses the refresh token
     */
    private function signedInToAnApplication(User $user): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key'], 'app.frontend_url' => 'https://planer.test']);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('App', ['https://app.example/callback'], false);
        $verifier = str_repeat('a-verifier-', 5);
        $session = [StrongAuthentication::SESSION_KEY => (string) $user->id];
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $this->withSession($session)->actingAs($user)->get('/oauth/authorize?'.http_build_query(['client_id' => $client->getKey(), 'redirect_uri' => 'https://app.example/callback', 'response_type' => 'code', 'scope' => 'openid profile', 'state' => 'xyz', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']))->assertRedirect();
        $token = $this->getJson('/oauth/consent')->json('authToken');
        parse_str((string) parse_url($this->postJson('/oauth/consent/approve', ['auth_token' => $token])->json('redirect'), PHP_URL_QUERY), $query);
        $tokens = $this->postJson('/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $client->getKey(), 'redirect_uri' => 'https://app.example/callback', 'code' => $query['code'], 'code_verifier' => $verifier])->assertOk();
        $info = function () use ($tokens): TestResponse {
            Auth::forgetGuards();

            return $this->withToken($tokens->json('access_token'))->getJson('/oauth/userinfo');
        };
        $refresh = fn (): TestResponse => $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->getKey(), 'refresh_token' => $tokens->json('refresh_token')]);

        return [$info, $refresh];
    }

    /** @return array{User, string} */
    private function withTwoFactor(): array
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user = $this->person();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['recovery-one'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return [$user, $secret];
    }
}
