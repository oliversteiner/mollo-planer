<?php

namespace Tests\Unit;

use App\Core\Rights\RegisteredRight;
use App\Support\Rights;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The list of rights is closed (docs/rollen-funktionen-rechte.md, §4): every
 * right is checked somewhere in the app, and has a short text in both
 * languages. That every check uses a right of the list is guaranteed by the
 * type: Rights::allows takes only a RegisteredRight.
 */
class RightUsageTest extends TestCase
{
    /**
     * Rights whose feature is built in a later step of docs/umsetzung.md.
     * When the step uses the right, its line here must go.
     *
     * @var array<string, string>
     */
    private const PENDING = [
        'system.view' => 'system-plan.md',
        'database.view' => 'system-plan.md',
    ];

    public function test_every_right_is_checked_somewhere_or_is_pending(): void
    {
        $used = $this->rightsUsedInApp();

        foreach (Rights::catalog()->all() as $right) {
            $isUsed = in_array($right->name, $used, true);
            $isPending = array_key_exists($right->value, self::PENDING);

            $this->assertTrue($isUsed || $isPending, "{$right->value} is checked nowhere and is not pending.");
            $this->assertFalse($isUsed && $isPending, "{$right->value} is checked now, remove it from PENDING.");
        }
    }

    public function test_pending_rights_are_real_rights(): void
    {
        foreach (array_keys(self::PENDING) as $value) {
            $this->assertNotNull(Rights::catalog()->find($value), "{$value} is no right.");
        }
    }

    public function test_every_right_has_a_short_text_in_both_languages(): void
    {
        foreach (Rights::catalog()->all() as $right) {
            foreach (['de', 'en'] as $locale) {
                $label = $right->label($locale);

                $this->assertNotSame('rights.'.$right->value, $label, "{$right->value} has no text in {$locale}.");
                $this->assertNotSame('', $label);
            }
        }
    }

    public function test_every_right_has_exactly_one_scope(): void
    {
        $system = Rights::ofScope(RegisteredRight::SCOPE_SYSTEM);
        $project = Rights::ofScope(RegisteredRight::SCOPE_PROJECT);

        $this->assertCount(count(Rights::catalog()->all()), [...$system, ...$project]);
        $this->assertSame([], array_uintersect($system, $project, fn (RegisteredRight $a, RegisteredRight $b): int => $a->value <=> $b->value));
    }

    /**
     * Case names used as Right::NAME, CoreRight::NAME or AddressbookRight::NAME in app/, outside the enums themselves and their registration.
     *
     * @return list<string>
     */
    private function rightsUsedInApp(): array
    {
        // The registration names three rights the base asks for by what they mean.
        $catalog = Rights::catalog();
        $names = [$catalog->viewAllAreas->name, $catalog->manageAllAreas->name, $catalog->deleteArea->name];

        foreach (Finder::create()->files()->in(app_path())->name('*.php')->notPath(['Enums/Right.php', 'Core/Rights/CoreRight.php', 'Core/Addressbook/AddressbookRight.php', 'Support/PlannerRights.php']) as $file) {
            preg_match_all('/\b(?:Core|Addressbook)?Right::([A-Z_]+)\b/', $file->getContents(), $matches);
            $names = [...$names, ...$matches[1]];
        }

        return array_values(array_unique(array_diff($names, ['SCOPE_PROJECT', 'SCOPE_SYSTEM'])));
    }
}
