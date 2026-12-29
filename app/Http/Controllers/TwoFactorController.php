<?php

namespace App\Http\Controllers;

use App\Enums\Purpose;
use App\Exceptions\ApiException;
use App\Http\Requests\ChallengeRequest;
use App\Http\Requests\DisableTwoFactorRequest;
use App\Http\Requests\EmptyRequest;
use App\Http\Requests\OtpRequest;
use App\Http\Requests\ReauthenticateRequest;
use App\Jobs\SendSecurityMail;
use App\Models\User;
use App\Services\Audit;
use App\Services\AuthService;
use App\Services\SessionService;
use App\Services\Throttle;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;

class TwoFactorController
{
    public function __construct(private TwoFactorService $twoFactor, private SessionService $sessions) {}

    public function verify(OtpRequest $request, AuthService $auth): JsonResponse
    {
        return response()->json(['data' => $auth->verifyLoginOtp(
            $request->validated('challenge_token'), $request->validated('otp'))]);
    }

    public function resend(ChallengeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->twoFactor->resend($request->validated('challenge_token'))], 202);
    }

    public function enable(ReauthenticateRequest $request): JsonResponse
    {
        $user = $request->user();
        Throttle::reauthenticate($user, $request->validated('password'));
        $this->assertDisabled($user);

        return response()->json(['data' => $this->twoFactor->challenge(
            $user, Purpose::TwoFactorEnable, $request->attributes->get('auth_session'))], 202);
    }

    public function confirm(OtpRequest $request): JsonResponse
    {
        $session = $request->attributes->get('auth_session');
        $this->assertDisabled($request->user());

        $enabledAt = $this->twoFactor->verify($request->validated('challenge_token'), $request->validated('otp'),
            Purpose::TwoFactorEnable, $session, function (User $user) use ($session) {
                $this->assertDisabled($user);
                $user->update(['two_factor_enabled' => true, 'two_factor_enabled_at' => now()]);
                $session->update(['two_factor_verified_at' => now()]);
                Audit::log('TWO_FACTOR_ENABLED', $user, $user);
                SendSecurityMail::dispatch($user->id, 'two_factor_enabled');

                return $user->two_factor_enabled_at;
            });

        return response()->json(['data' => ['enabled' => true, 'enabled_at' => $enabledAt]]);
    }

    public function requestDisable(ReauthenticateRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->assertCanDisable($user);
        Throttle::reauthenticate($user, $request->validated('password'));

        return response()->json(['data' => $this->twoFactor->challenge(
            $user, Purpose::TwoFactorDisable, $request->attributes->get('auth_session'))], 202);
    }

    public function disable(DisableTwoFactorRequest $request): JsonResponse
    {
        $session = $request->attributes->get('auth_session');
        $this->assertCanDisable($request->user());
        Throttle::reauthenticate($request->user(), $request->validated('password'));

        $this->twoFactor->verify($request->validated('challenge_token'), $request->validated('otp'),
            Purpose::TwoFactorDisable, $session, function (User $user) use ($session) {
                $this->assertCanDisable($user);
                $user->update(['two_factor_enabled' => false, 'two_factor_enabled_at' => null]);
                $this->sessions->revokeAll($user, 'TWO_FACTOR_DISABLED', $session->id);
                Audit::log('TWO_FACTOR_DISABLED', $user, $user);
                SendSecurityMail::dispatch($user->id, 'two_factor_disabled');
            });

        return response()->json(['data' => ['enabled' => false]]);
    }

    public function status(EmptyRequest $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'enabled' => $user->two_factor_enabled,
            'method' => 'EMAIL_OTP',
            'required_by_tenant' => $user->tenant->two_factor_required,
            'enabled_at' => $user->two_factor_enabled_at,
        ]]);
    }

    private function assertDisabled(User $user): void
    {
        if ($user->two_factor_enabled) {
            throw new ApiException(409, 'TWO_FACTOR_ALREADY_ENABLED', 'La vérification en deux étapes est déjà active.');
        }
    }

    private function assertCanDisable(User $user): void
    {
        if ($user->tenant->two_factor_required) {
            throw ApiException::forbidden('TWO_FACTOR_REQUIRED_BY_TENANT', 'Votre entreprise impose la vérification en deux étapes.');
        }
        if (! $user->two_factor_enabled) {
            throw new ApiException(409, 'TWO_FACTOR_NOT_ENABLED', "La vérification en deux étapes n'est pas active.");
        }
    }
}
