<?php

namespace Tests\Feature\GraphQL;

use App\Enums\IconSet;
use App\Models\AppSetting;
use App\Support\AppSettings;

/**
 * The icons of the installation (Auftrag 160). That everybody may read the value without a login is in StatusTest.
 */
class IconSetTest extends GraphQLTestCase
{
    private const MUTATION = 'mutation ($icons: IconSet!) { setIconSet(icons: $icons) { icons } }';

    public function test_the_standard_is_free(): void
    {
        $this->as('member')->gql('{ appSettings { icons } }')->assertJsonPath('data.appSettings.icons', 'FREE');
    }

    public function test_an_admin_switches_to_pro_and_back(): void
    {
        $this->as('admin')->gql(self::MUTATION, ['icons' => 'PRO'])->assertJsonPath('data.setIconSet.icons', 'PRO');
        $this->assertSame(IconSet::PRO, AppSettings::iconSet());

        $this->as('admin')->gql(self::MUTATION, ['icons' => 'FREE'])->assertJsonPath('data.setIconSet.icons', 'FREE');
        $this->assertSame(IconSet::FREE, AppSettings::iconSet());
    }

    public function test_only_people_who_may_change_settings_set_it(): void
    {
        $this->assertUnauthorized($this->as('projektleitung')->gql(self::MUTATION, ['icons' => 'PRO']));

        $this->assertSame(IconSet::FREE, AppSettings::iconSet());
    }

    public function test_an_unknown_set_is_refused(): void
    {
        $this->as('admin')->gql(self::MUTATION, ['icons' => 'THIN'])->assertGraphQLErrorMessage('Variable "$icons" got invalid value "THIN"; Value "THIN" does not exist in "IconSet" enum.');

        $this->assertSame(IconSet::FREE, AppSettings::iconSet());
    }

    public function test_a_stored_value_that_is_no_set_counts_as_free(): void
    {
        foreach (['thin', true, ['pro']] as $value) {
            AppSetting::query()->updateOrCreate(['key' => 'icons'], ['value' => $value]);

            $this->assertSame(IconSet::FREE, AppSettings::iconSet());
        }
    }
}
