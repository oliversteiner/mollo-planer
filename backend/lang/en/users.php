<?php

/*
 * Deactivating and reactivating a person (App\Services\UserDeactivation).
 */
return [
    'refusal' => [
        'AGENT_ACCOUNT' => '":name" is an agent. Deactivate and reactivate agents on the page Agents.',
        'OWN_ACCOUNT' => 'You cannot deactivate your own account.',
        'LAST_ADMIN' => '":name" is the last active person who may manage users or roles. Give another person this role first.',
    ],
];
