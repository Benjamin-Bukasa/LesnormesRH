<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivateRequest;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\EmptyRequest;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RefreshTokenRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\SecurityLogsRequest;
use App\Models\SecurityEvent;
use App\Services\AuthService;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class AuthController
{
    public function __construct(private AuthService $auth, private SessionService $sessions) {}

    public function activate(ActivateRequest $request): JsonResponse
    {
        $this->auth->activate($request->validated('invitation_token'), $request->validated('password'));

        return $this->message('Compte activé. Vous pouvez vous connecter.');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->auth->login(
            $request->validated('tenant_slug'), $request->validated('email'), $request->validated('password'))]);
    }

    public function logout(RefreshTokenRequest $request): JsonResponse
    {
        $this->sessions->logout($request->validated('refresh_token'), $request->bearerToken());

        return $this->message('Déconnexion effectuée.');
    }

    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->sessions->refresh($request->validated('refresh_token'))]);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->auth->forgotPassword($request->validated('tenant_slug'), $request->validated('email'));

        return $this->message('Si ce compte existe, un email de réinitialisation a été envoyé.', 202);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->auth->resetPassword($request->validated('reset_token'), $request->validated('password'));

        return $this->message('Mot de passe modifié. Vous pouvez vous connecter.');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->auth->changePassword($request->user(), $request->attributes->get('auth_session'),
            $request->validated('current_password'), $request->validated('new_password'));

        return $this->message('Mot de passe modifié.');
    }

    public function me(EmptyRequest $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'middle_name' => $user->middle_name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'tenant' => $user->tenant->only('id', 'name', 'slug'),
            'role' => $user->role->only('id', 'code', 'name'),
            'permissions' => $user->role->permissions,
            'two_factor' => ['enabled' => $user->two_factor_enabled, 'required_by_tenant' => $user->tenant->two_factor_required],
        ]]);
    }

    public function securityLogs(SecurityLogsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = SecurityEvent::where('tenant_id', $request->user()->tenant_id)
            ->where('user_id', $request->user()->id)
            ->when($filters['event_type'] ?? null, fn ($q, $type) => $q->where('event_type', $type))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from)->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to)->utc()))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(perPage: (int) ($filters['limit'] ?? 20), page: (int) ($filters['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map->only('id', 'event_type', 'status', 'created_at', 'ip_address', 'user_agent'),
            'meta' => Pagination::meta($page),
        ]);
    }

    private function message(string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
