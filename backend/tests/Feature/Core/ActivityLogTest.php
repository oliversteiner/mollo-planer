<?php

namespace Tests\Feature\Core;

use App\Core\Activity\Activity;
use App\Core\Activity\ActivityAction;
use App\Core\Activity\ActivityChannel;
use App\Core\Activity\ActivityContext;
use App\Core\Activity\ActivityEntry;
use App\Core\Activity\ActivityField;
use App\Core\Activity\ActivitySubject;
use App\Core\Activity\ActivityTypes;
use App\Core\Activity\ActorKind;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Fixtures\Activity\RecordedProject;
use Tests\TestCase;

/** The activity log of the base (Auftrag 53 A, docs/protokoll.md): what is written, what never is, and that it stays. */
#[Group('mariadb')]
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(ActivityTypes::class)
            ->models(RecordedProject::class)
            ->type('probe', ['flag' => ActivityField::VALUE, 'person' => ActivityField::USER]);
    }

    public function test_the_life_of_an_element_is_recorded(): void
    {
        $project = RecordedProject::query()->create(['name' => 'Podcast']);
        $project->update(['name' => 'Radio']);
        $project->delete();
        $project->restore();
        $project->forceDelete();

        $this->assertSame(['created', 'updated', 'deleted', 'restored', 'purged'], $this->actions());
        $this->assertSame(
            [['recorded_project', $project->id, 'Podcast'], ['recorded_project', $project->id, 'Radio']],
            ActivityEntry::query()->orderBy('id')->limit(2)->get()->map(fn (ActivityEntry $entry): array => [$entry->subject_type, $entry->subject_id, $entry->subject_label])->all(),
        );
        $this->assertNull(ActivityEntry::query()->orderBy('id')->firstOrFail()->changes, 'the first change holds the old values');
    }

    public function test_the_title_stays_readable_after_the_element_is_gone_for_good(): void
    {
        $project = RecordedProject::query()->create(['name' => 'Podcast']);
        $project->forceDelete();

        $this->assertSame(['Podcast', 'Podcast'], ActivityEntry::query()->pluck('subject_label')->all());
        $this->assertSame([null], ActivityEntry::query()->where('action', 'created')->pluck('project_id')->all(), 'the project itself is gone');
    }

    public function test_old_and_new_value_are_readable_and_texts_are_only_noted(): void
    {
        $project = RecordedProject::query()->create(['name' => 'Podcast', 'description' => '{"a":1}']);
        $project->update(['name' => 'Radio «Zürich»', 'description' => '{"a":"very secret text"}', 'archived_at' => '2026-12-31 10:00:00']);

        $entry = $this->last();
        $this->assertEquals(['name' => ['Podcast', 'Radio «Zürich»'], 'description' => true, 'archived_at' => [null, '2026-12-31']], $entry->changes);
        $this->assertStringNotContainsString('secret', (string) DB::table('activity_log')->pluck('changes')->implode(' '));
    }

    public function test_a_field_that_is_not_listed_never_appears(): void
    {
        $project = RecordedProject::query()->create(['name' => 'Podcast']);
        $project->update(['icon' => 'new-secret']);
        $this->assertSame(['created'], $this->actions(), 'only an unlisted field changed: no entry');

        $project->update(['name' => 'Radio', 'icon' => 'other-secret']);
        $this->assertSame(['name'], array_keys((array) $this->last()->changes));

        $this->record(new ActivitySubject('probe', 1), ['flag' => [false, true], 'password' => ['a', 'new-secret']]);
        $this->assertSame(['flag' => [false, true]], $this->last()->changes);
        $this->assertStringNotContainsString('secret', DB::table('activity_log')->get()->toJson());
    }

    public function test_a_value_that_is_long_or_no_plain_value_is_only_noted(): void
    {
        $this->record(new ActivitySubject('probe', 1), ['flag' => ['a', str_repeat('x', 301)]]);
        $this->assertSame(['flag' => true], $this->last()->changes);

        $this->record(new ActivitySubject('probe', 1), ['flag' => [['a' => 1], null]]);
        $this->assertSame(['flag' => true], $this->last()->changes);
    }

    public function test_people_are_references_and_never_names(): void
    {
        $person = User::factory()->create(['name' => 'Lindita Berisha', 'email' => 'lindita@example.ch']);
        Auth::login($person);

        $this->record(new ActivitySubject('probe', 1), ['person' => [null, $person->id]]);

        $this->assertSame(['person' => [null, ['user' => $person->id]]], $this->last()->changes);
        $this->assertStringNotContainsStringIgnoringCase('lindita', DB::table('activity_log')->get()->toJson());
    }

    public function test_an_unknown_kind_is_refused_and_no_kind_is_registered_twice(): void
    {
        $types = $this->app->make(ActivityTypes::class);

        try {
            $types->type('probe');
            $this->fail('registered twice');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $this->record(new ActivitySubject('unknown', 1));
    }

    public function test_the_entry_shares_the_transaction_of_the_change(): void
    {
        try {
            DB::transaction(function (): void {
                RecordedProject::query()->create(['name' => 'Podcast']);
                $this->assertSame(['created'], $this->actions());
                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->actions());
    }

    public function test_changes_without_an_event_leave_no_entry(): void
    {
        $project = RecordedProject::query()->create(['name' => 'Podcast']);
        $project->fill(['name' => 'Quiet'])->saveQuietly();
        RecordedProject::query()->whereKey($project->id)->update(['name' => 'By query']);
        $project->refresh()->save();

        $this->assertSame(['created'], $this->actions());
    }

    public function test_the_actor_is_a_person_an_agent_or_the_system(): void
    {
        $person = User::factory()->create();
        $agent = User::factory()->agent()->create();
        $context = $this->app->make(ActivityContext::class);

        $this->record(new ActivitySubject('probe', 1));
        $context->actingAs($agent, fn () => $this->record(new ActivitySubject('probe', 2)));
        Auth::login($person);
        $this->record(new ActivitySubject('probe', 3));
        $context->actingAs($agent, fn () => $this->record(new ActivitySubject('probe', 4)));

        $this->assertSame(
            [[null, ActorKind::SYSTEM], [$agent->id, ActorKind::AGENT], [$person->id, ActorKind::USER], [$agent->id, ActorKind::AGENT]],
            ActivityEntry::query()->orderBy('id')->get()->map(fn (ActivityEntry $entry): array => [$entry->actor_id, $entry->actor_kind])->all(),
        );
    }

    public function test_a_deleted_account_leaves_its_entries_without_a_name(): void
    {
        $person = User::factory()->create(['name' => 'Lindita Berisha', 'email' => 'lindita@example.ch']);
        $this->app->make(ActivityContext::class)->actingAs($person, fn () => $this->record(new ActivitySubject('probe', 1)));
        $person->delete();

        $entry = $this->last();
        $this->assertNull($entry->actor_id);
        $this->assertSame(ActorKind::USER, $entry->actor_kind, 'tells a deleted account from the system');
        $this->assertStringNotContainsStringIgnoringCase('lindita', DB::table('activity_log')->get()->toJson());
    }

    public function test_groups_and_channels_nest_and_come_back_also_after_an_error(): void
    {
        $context = $this->app->make(ActivityContext::class);
        $outside = $context->origin();

        $context->through(ActivityChannel::MCP, function () use ($context, $outside): void {
            $mcp = $context->origin();
            $this->assertNotSame($outside->batchId, $mcp->batchId);
            $this->assertSame('Claude', $mcp->access);

            $context->batch(function () use ($context, $mcp): void {
                $this->assertNotSame($mcp->batchId, $context->origin()->batchId);
                $this->assertSame([ActivityChannel::MCP, 'Claude'], [$context->origin()->channel, $context->origin()->access]);
            });
            $context->within(ActivityChannel::ASSISTANT, function () use ($context, $mcp): void {
                $this->assertSame([ActivityChannel::ASSISTANT, $mcp->batchId, null], [$context->origin()->channel, $context->origin()->batchId, $context->origin()->access]);
            });
        }, 'Claude');

        try {
            $context->batch(fn () => throw new RuntimeException);
        } catch (RuntimeException) {
        }

        $this->assertSame($outside, $context->origin());
    }

    public function test_long_names_are_cut_to_the_column(): void
    {
        $this->app->make(ActivityContext::class)->through(
            ActivityChannel::MCP,
            fn () => $this->record(new ActivitySubject('probe', 1, str_repeat('ä', 250))),
            str_repeat('b', 255),
        );

        $entry = $this->last();
        $this->assertSame([200, 80], [mb_strlen((string) $entry->subject_label), mb_strlen((string) $entry->access)]);
    }

    /** @param  callable(ActivityEntry): mixed  $change */
    #[DataProvider('attemptsToChangeAnEntry')]
    public function test_an_entry_is_neither_changed_nor_deleted(callable $change): void
    {
        $this->record(new ActivitySubject('probe', 1, 'As it was'));
        $before = DB::table('activity_log')->get()->toJson();

        try {
            $change($this->last());
            $this->fail('The entry was changed.');
        } catch (LogicException) {
            $this->assertSame($before, DB::table('activity_log')->get()->toJson());
        }
    }

    /** @return array<string, array{callable(ActivityEntry): mixed}> */
    public static function attemptsToChangeAnEntry(): array
    {
        return [
            'save' => [fn (ActivityEntry $entry) => $entry->forceFill(['subject_label' => 'Changed'])->save()],
            'delete' => [fn (ActivityEntry $entry) => $entry->delete()],
            'destroy' => [fn (ActivityEntry $entry) => ActivityEntry::destroy($entry->id)],
            'update by query' => [fn () => ActivityEntry::query()->update(['subject_label' => 'Changed'])],
            'delete by query' => [fn () => ActivityEntry::query()->where('id', '>', 0)->delete()],
            'increment' => [fn () => ActivityEntry::query()->increment('subject_id')],
            'truncate' => [fn () => ActivityEntry::query()->truncate()],
        ];
    }

    /** @param  array<string, array{mixed, mixed}>  $changes */
    private function record(ActivitySubject $subject, array $changes = []): void
    {
        $this->app->make(Activity::class)->record($subject, ActivityAction::UPDATED, $changes);
    }

    private function last(): ActivityEntry
    {
        return ActivityEntry::query()->orderByDesc('id')->firstOrFail();
    }

    /** @return list<string> */
    private function actions(): array
    {
        return ActivityEntry::query()->orderBy('id')->get()->map(fn (ActivityEntry $entry): string => $entry->action->value)->values()->all();
    }
}
