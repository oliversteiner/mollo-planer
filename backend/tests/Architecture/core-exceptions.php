<?php

use App\Core\Accounts\AgentAccounts;
use App\Core\Accounts\Local\AccountSnapshots;
use App\Core\Agents\AgentAdministration;
use App\Core\Agents\AgentDirectory;
use App\Core\Agents\AgentInstructions;
use App\Core\Agents\AgentLaunchConfig;
use App\Core\Agents\AgentPolicy;
use App\Core\Agents\AgentProfile;
use App\Core\Agents\AgentSharedRules;
use App\Core\Agents\GraphQL\AgentFields;
use App\Core\Agents\GraphQL\AgentMutations;
use App\Core\Agents\GraphQL\AgentQueries;
use App\Core\Identity\AuthorizationEligibility;
use App\Core\Identity\Http\Middleware\EnsureMayAuthorize;
use App\Core\Identity\Http\Middleware\EnsureStrongAuthenticationForOAuth;
use App\Core\Identity\OAuthClients;
use App\Core\Identity\Policies\OAuthClientPolicy;
use App\Models\User;
use App\Planer\RichText\MarkdownToTiptap;
use App\Planer\RichText\Mode;
use App\Planer\RichText\Profile;
use App\Planer\RichText\TiptapToMarkdown;
use App\Support\RichTextDocument;

/*
 * Known imports from App\Core into the domain of the planner (Auftrag 123, docs/kit-landkarte.md). The list can
 * only shrink: tests/Architecture/CoreBoundaryTest.php fails on a new import that is not here and on an entry that is
 * no longer needed. Each entry names the class, the imported class and the step that removes it.
 *
 * User holds only the account since Auftrag 126 (K3a), but it stays in App\Models until K6. Only then do its imports
 * become imports inside App\Core, so the entries below stay until that step.
 */

return [
    ['class' => AgentAccounts::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AccountSnapshots::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentAdministration::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentDirectory::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentInstructions::class, 'imports' => MarkdownToTiptap::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => Mode::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => Profile::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => TiptapToMarkdown::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => RichTextDocument::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentLaunchConfig::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentPolicy::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentProfile::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentSharedRules::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentFields::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentMutations::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AgentQueries::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => AuthorizationEligibility::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => EnsureMayAuthorize::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => EnsureStrongAuthenticationForOAuth::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => OAuthClients::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
    ['class' => OAuthClientPolicy::class, 'imports' => User::class, 'until' => 'K6 · move the user into App\Core'],
];
