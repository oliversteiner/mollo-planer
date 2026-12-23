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
use App\Core\Rights\DefaultsAddMissing;
use App\Enums\Right;
use App\Models\Project;
use App\Models\User;
use App\Planer\RichText\MarkdownToTiptap;
use App\Planer\RichText\Mode;
use App\Planer\RichText\Profile;
use App\Planer\RichText\TiptapToMarkdown;
use App\Services\ProjectMembership;
use App\Support\RichTextDocument;
use App\Support\Rights;

/*
 * Known imports from App\Core into the domain of the planner (Auftrag 123, docs/kit-landkarte.md). The list can
 * only shrink: tests/Architecture/CoreBoundaryTest.php fails on a new import that is not here and on an entry that is
 * no longer needed. Each entry names the class, the imported class and the step that removes it.
 */

return [
    ['class' => AgentAccounts::class, 'imports' => Right::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AgentAccounts::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentAccounts::class, 'imports' => Rights::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AccountSnapshots::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentAdministration::class, 'imports' => Right::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AgentAdministration::class, 'imports' => Project::class, 'until' => 'K2 · area instead of project'],
    ['class' => AgentAdministration::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentAdministration::class, 'imports' => ProjectMembership::class, 'until' => 'K2 · area instead of project'],
    ['class' => AgentAdministration::class, 'imports' => Rights::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AgentDirectory::class, 'imports' => Project::class, 'until' => 'K2 · area instead of project'],
    ['class' => AgentDirectory::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentDirectory::class, 'imports' => Rights::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AgentInstructions::class, 'imports' => MarkdownToTiptap::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => Mode::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => Profile::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => TiptapToMarkdown::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentInstructions::class, 'imports' => RichTextDocument::class, 'until' => 'K6 · decide on the RichText of agent instructions (question in the report of Auftrag 123)'],
    ['class' => AgentLaunchConfig::class, 'imports' => Project::class, 'until' => 'K2 · area instead of project'],
    ['class' => AgentLaunchConfig::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentPolicy::class, 'imports' => Right::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AgentPolicy::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentPolicy::class, 'imports' => Rights::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => AgentProfile::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentSharedRules::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentFields::class, 'imports' => Project::class, 'until' => 'K2 · area instead of project'],
    ['class' => AgentFields::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentMutations::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AgentQueries::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => AuthorizationEligibility::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => EnsureMayAuthorize::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => EnsureStrongAuthenticationForOAuth::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => OAuthClients::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => OAuthClientPolicy::class, 'imports' => Right::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => OAuthClientPolicy::class, 'imports' => User::class, 'until' => 'K3 · separate the user'],
    ['class' => OAuthClientPolicy::class, 'imports' => Rights::class, 'until' => 'K2 · rights through a contract and a registration'],
    ['class' => DefaultsAddMissing::class, 'imports' => Rights::class, 'until' => 'K2 · rights through a contract and a registration'],
];
