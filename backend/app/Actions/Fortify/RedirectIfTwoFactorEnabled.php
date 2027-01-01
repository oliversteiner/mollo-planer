<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\AppSettings;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login step "ask for the 2FA code". Skipped when an admin has switched
 * two-factor authentication off (only possible outside production); the
 * next step of the login pipeline then checks the password.
 */
class RedirectIfTwoFactorEnabled extends RedirectIfTwoFactorAuthenticatable
{
    /**
     * @param  Request  $request
     * @param  callable  $next
     * @return mixed
     */
    public function handle($request, $next)
    {
        if (! AppSettings::twoFactorEnabled()) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    /**
     * A deactivated person gets the answer of a wrong password already here, not the question for the code.
     *
     * @param  Request  $request
     * @param  mixed  $user
     * @return Response
     */
    protected function twoFactorChallengeResponse($request, $user)
    {
        if ($user instanceof User && $user->isDeactivated()) {
            $this->fireFailedEvent($request, $user);
            $this->throwFailedAuthenticationException($request);
        }

        return parent::twoFactorChallengeResponse($request, $user);
    }
}
