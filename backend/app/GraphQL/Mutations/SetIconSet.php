<?php

namespace App\GraphQL\Mutations;

use App\Enums\IconSet;
use App\GraphQL\Queries\AppSettings as AppSettingsQuery;
use App\Models\Role;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;

/**
 * Chooses the icons of the whole installation (settings.manage, checked by @can). Whether the Pro files are on the server
 * is not known here: they lie in the document root of the frontend, which checks them itself and shows Free without them.
 */
class SetIconSet
{
    /**
     * @param  array{icons: string}  $args
     * @return array{twoFactorEnabled: bool, twoFactorSwitchable: bool, isTestEnvironment: bool, projectCreatorRole: Role, icons: IconSet}
     */
    public function __invoke(mixed $root, array $args): array
    {
        DB::transaction(fn () => AppSettings::setIconSet(IconSet::from($args['icons'])));

        return (new AppSettingsQuery)();
    }
}
