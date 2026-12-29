<?php

namespace App\Core\Activity;

use Illuminate\Contracts\Auth\Authenticatable;

/** One state of ActivityContext: the entrance, the access used there, the group, and a fixed account if there is one. */
final readonly class ActivityOrigin
{
    public function __construct(
        public ActivityChannel $channel,
        public string $batchId,
        public ?string $access = null,
        public ?Authenticatable $account = null,
    ) {}
}
