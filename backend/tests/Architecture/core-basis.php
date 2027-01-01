<?php

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\PasswordValidationRules;
use App\Actions\Fortify\RedirectIfTwoFactorEnabled;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Actions\ReviewRegistration;
use App\Console\Commands\CreateAdmin;
use App\Console\Commands\CreateAgent;
use App\Console\Commands\CreateUser;
use App\Console\Commands\McpUsage;
use App\Console\Commands\PermissionsSyncDefaults;
use App\Console\Commands\PruneUnverifiedUsers;
use App\Console\Commands\UserApprove;
use App\Console\Commands\UserDeactivate;
use App\Console\Commands\UserDelete;
use App\Console\Commands\UserEmail;
use App\Console\Commands\UserPassword;
use App\Console\Commands\UserToken;
use App\Console\Commands\UserTwoFactor;
use App\Console\Concerns\AsksBeforeWriting;
use App\Console\Concerns\ManagesUserAccounts;
use App\Console\ConsoleLocale;
use App\Enums\Locale;
use App\Enums\ProjectRole;
use App\Enums\TwoFactorAction;
use App\Enums\UserActivity;
use App\Enums\UserRole;
use App\GraphQL\Concerns\ConfirmsPassword;
use App\GraphQL\Concerns\ResolvesViewer;
use App\GraphQL\Directives\FilterDirective;
use App\GraphQL\Errors\AccountRefusal;
use App\GraphQL\Errors\TranslatedRefusalHandler;
use App\GraphQL\Mutations\ApproveUser;
use App\GraphQL\Mutations\CreateApiToken;
use App\GraphQL\Mutations\DeleteApiToken;
use App\GraphQL\Mutations\DeleteUserAvatar;
use App\GraphQL\Mutations\ManageRoleFunctions;
use App\GraphQL\Mutations\ManageRoles;
use App\GraphQL\Mutations\RejectUser;
use App\GraphQL\Mutations\ResetUserTwoFactor;
use App\GraphQL\Mutations\UpdateAppSettings;
use App\GraphQL\Mutations\UpdateMyAvatar;
use App\GraphQL\Mutations\UpdateMyNotifications;
use App\GraphQL\Mutations\UserDeactivationMutations;
use App\GraphQL\Queries\MemberCandidates;
use App\GraphQL\Queries\PermissionMatrixQuery;
use App\GraphQL\Queries\RightsOfScope;
use App\GraphQL\Queries\RoleFunctions;
use App\GraphQL\Queries\Roles;
use App\GraphQL\Queries\ViewerRights;
use App\GraphQL\Resolvers\ProjectViewerRights;
use App\GraphQL\Resolvers\ViewerRole;
use App\GraphQL\Scalars\DateTime;
use App\GraphQL\Validators\Mutation\DeleteUserValidator;
use App\GraphQL\Validators\Mutation\UpdateMyAvatarValidator;
use App\GraphQL\Validators\Mutation\UpdateUserValidator;
use App\GraphQL\Validators\PdfFrameInputValidator;
use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\StatusController;
use App\Http\Middleware\AuthenticateMcp;
use App\Http\Middleware\EndDeactivatedSession;
use App\Http\Middleware\EnsureApproved;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\EnsureMcpToken;
use App\Http\Middleware\EnsureNotAgent;
use App\Http\Middleware\EnsureStrongAuthentication;
use App\Http\Middleware\ProtectAccountSecurityRoutes;
use App\Http\Middleware\RedirectIfStronglyAuthenticated;
use App\Http\Middleware\SetLocaleFromRequest;
use App\Http\Responses\NeutralPasswordResetLinkResponse;
use App\Listeners\ConfirmPasswordOnLogin;
use App\Listeners\MarkSessionAsStrong;
use App\Listeners\NotifyAdminsOfPendingUser;
use App\Listeners\NotifyOfSecurityChange;
use App\Listeners\RefuseAgentLogin;
use App\Listeners\RefuseDeactivatedLogin;
use App\Listeners\RevokeStrongSessionWithoutFactor;
use App\Listeners\SkipDeactivatedRecipients;
use App\Listeners\SkipMailForAgents;
use App\Mcp\ServerInstructions;
use App\Mcp\ToolAdapter;
use App\Mcp\ToolUsage;
use App\Models\AppSetting;
use App\Models\Concerns\HasRole;
use App\Models\Concerns\RecordsCreator;
use App\Models\Concerns\VisibleToViewer;
use App\Models\Role;
use App\Models\RoleFunction;
use App\Notifications\AccountApproved;
use App\Notifications\AccountRejected;
use App\Notifications\AgentAccessChange;
use App\Notifications\RegistrationForExistingAddress;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SecurityChange;
use App\Notifications\UserAwaitingApproval;
use App\Notifications\UserInvited;
use App\Notifications\VerifyRegistrationEmail;
use App\Observers\UserObserver;
use App\Policies\Concerns\ChecksProjectAbilities;
use App\Policies\UserPolicy;
use App\Providers\FortifyServiceProvider;
use App\Rules\FontAwesomeIconRule;
use App\Rules\NoAgentIdentifier;
use App\Services\AccountChange;
use App\Services\AgentAccess;
use App\Services\RoleAdministration;
use App\Services\UserAvatar;
use App\Services\UserDeactivation;
use App\Services\UserDeletion;
use App\Services\UserInvitation;
use App\Services\UserSecurity;
use App\Support\AccountReadiness;
use App\Support\AppSettings;
use App\Support\BuildInfo;
use App\Support\ClosestName;
use App\Support\DeploymentEnvironment;
use App\Support\McpScopes;
use App\Support\McpTokens;
use App\Support\PasswordPolicy;
use App\Support\PermissionMatrix;
use App\Support\Rights;
use App\Support\RightsDefaults;
use App\Support\StrongAuthentication;
use App\Support\TextSearch;
use App\Tools\CreateAgentToken;
use App\Tools\GetAgentLaunchConfig;
use App\Tools\ListUsers;
use App\Tools\RevokeAgentToken;
use App\Tools\Support\ConfirmsAgentAccess;
use App\Tools\Support\GraphQLFailed;
use App\Tools\Support\GraphQLRunner;
use App\Tools\Support\LikeSearch;
use App\Tools\Support\McpCursor;
use App\Tools\Support\McpText;
use App\Tools\Support\ToolArguments;
use App\Tools\Tool;
use App\Tools\ToolRegistry;
use App\Tools\ToolResult;
use App\Tools\WhoAmI;

/*
 * Classes outside App\Core that docs/kit-landkarte.md rates core or identity (Auftrag 123). App\Core may use
 * them; K6 moves them into App\Core, and the test then asks to take them off this list. Everything else outside
 * App\Core is the domain of the planner (or mixed) and needs an entry in core-exceptions.php.
 */

return [
    CreateNewUser::class,
    PasswordValidationRules::class,
    RedirectIfTwoFactorEnabled::class,
    ResetUserPassword::class,
    UpdateUserPassword::class,
    UpdateUserProfileInformation::class,
    ReviewRegistration::class,
    CreateAdmin::class,
    CreateAgent::class,
    CreateUser::class,
    McpUsage::class,
    PermissionsSyncDefaults::class,
    PruneUnverifiedUsers::class,
    UserApprove::class,
    UserDelete::class,
    UserEmail::class,
    UserPassword::class,
    App\Console\Commands\UserRole::class,
    UserToken::class,
    UserTwoFactor::class,
    AsksBeforeWriting::class,
    ManagesUserAccounts::class,
    ConsoleLocale::class,
    Locale::class,
    TwoFactorAction::class,
    UserActivity::class,
    UserRole::class,
    ProjectRole::class,
    ConfirmsPassword::class,
    ResolvesViewer::class,
    FilterDirective::class,
    TranslatedRefusalHandler::class,
    ApproveUser::class,
    App\GraphQL\Mutations\CreateAgentToken::class,
    CreateApiToken::class,
    App\GraphQL\Mutations\CreateUser::class,
    DeleteApiToken::class,
    DeleteUserAvatar::class,
    ManageRoleFunctions::class,
    ManageRoles::class,
    RejectUser::class,
    ResetUserTwoFactor::class,
    App\GraphQL\Mutations\RevokeAgentToken::class,
    UpdateAppSettings::class,
    UpdateMyAvatar::class,
    UpdateMyNotifications::class,
    App\GraphQL\Queries\AppSettings::class,
    MemberCandidates::class,
    PermissionMatrixQuery::class,
    RightsOfScope::class,
    RoleFunctions::class,
    Roles::class,
    ViewerRights::class,
    App\GraphQL\Resolvers\UserSecurity::class,
    ProjectViewerRights::class,
    ViewerRole::class,
    DateTime::class,
    DeleteUserValidator::class,
    UpdateMyAvatarValidator::class,
    UpdateUserValidator::class,
    PdfFrameInputValidator::class,
    AcceptInvitationController::class,
    EmailVerificationController::class,
    RegisterController::class,
    Controller::class,
    StatusController::class,
    AuthenticateMcp::class,
    UserDeactivate::class,
    AccountRefusal::class,
    UserDeactivationMutations::class,
    EndDeactivatedSession::class,
    RefuseDeactivatedLogin::class,
    SkipDeactivatedRecipients::class,
    UserDeactivation::class,
    EnsureApproved::class,
    EnsureEmailVerified::class,
    EnsureMcpToken::class,
    EnsureNotAgent::class,
    EnsureStrongAuthentication::class,
    ProtectAccountSecurityRoutes::class,
    RedirectIfStronglyAuthenticated::class,
    SetLocaleFromRequest::class,
    NeutralPasswordResetLinkResponse::class,
    ConfirmPasswordOnLogin::class,
    MarkSessionAsStrong::class,
    NotifyAdminsOfPendingUser::class,
    NotifyOfSecurityChange::class,
    RefuseAgentLogin::class,
    RevokeStrongSessionWithoutFactor::class,
    SkipMailForAgents::class,
    ServerInstructions::class,
    ToolAdapter::class,
    ToolUsage::class,
    AppSetting::class,
    HasRole::class,
    RecordsCreator::class,
    VisibleToViewer::class,
    Role::class,
    RoleFunction::class,
    AccountApproved::class,
    AccountRejected::class,
    AgentAccessChange::class,
    RegistrationForExistingAddress::class,
    ResetPasswordNotification::class,
    SecurityChange::class,
    UserAwaitingApproval::class,
    UserInvited::class,
    VerifyRegistrationEmail::class,
    ChecksProjectAbilities::class,
    UserPolicy::class,
    FortifyServiceProvider::class,
    FontAwesomeIconRule::class,
    NoAgentIdentifier::class,
    AccountChange::class,
    AgentAccess::class,
    RoleAdministration::class,
    UserAvatar::class,
    UserDeletion::class,
    UserObserver::class,
    UserInvitation::class,
    UserSecurity::class,
    AccountReadiness::class,
    AppSettings::class,
    BuildInfo::class,
    ClosestName::class,
    DeploymentEnvironment::class,
    McpScopes::class,
    McpTokens::class,
    PasswordPolicy::class,
    PermissionMatrix::class,
    Rights::class,
    RightsDefaults::class,
    StrongAuthentication::class,
    TextSearch::class,
    CreateAgentToken::class,
    GetAgentLaunchConfig::class,
    ListUsers::class,
    RevokeAgentToken::class,
    ConfirmsAgentAccess::class,
    GraphQLFailed::class,
    GraphQLRunner::class,
    LikeSearch::class,
    McpCursor::class,
    McpText::class,
    ToolArguments::class,
    Tool::class,
    ToolRegistry::class,
    ToolResult::class,
    WhoAmI::class,
];
