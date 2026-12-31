<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Jobs\SendSecurityMail;
use App\Models\Employee;
use App\Models\Role;
use App\Models\SecurityToken;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/** Création et administration des comptes d'une entreprise. */
class AccountService
{
    public function __construct(private SessionService $sessions) {}

    /** Cas d'usage unique de POST /users et POST /auth/register. */
    public function create(User $actor, array $data): User
    {
        try {
            return Tx::run(function () use ($actor, $data) {
                $tenant = $this->lockUsableTenant($actor);
                $role = $this->assignableRole($actor, $data['role_id']);
                $this->assertEmployee($actor, $data['employee_id'] ?? null);

                if (User::where('email', $data['email'])->exists()) {
                    throw self::emailTaken();
                }
                if (self::usedSeats($tenant) >= $tenant->currentSubscription()->max_users) {
                    throw new ApiException(409, 'USER_LIMIT_REACHED', "Le nombre maximal d'utilisateurs de l'abonnement est atteint.");
                }

                $user = User::create([
                    ...$data,
                    'tenant_id' => $tenant->id,
                    'role_id' => $role->id,
                    'status' => UserStatus::Pending,
                    'created_by' => $actor->id,
                ]);
                $this->invite($user);
                Audit::log('ACCOUNT_CREATED', $user, $actor);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::emailTaken();
        }
    }

    public function update(User $actor, string $id, array $data): User
    {
        return Tx::run(function () use ($actor, $id, $data) {
            $user = $this->find($actor, $id, lock: true);
            $this->assertEmployee($actor, $data['employee_id'] ?? null);
            $user->update($data);
            Audit::log('ACCOUNT_UPDATED', $user, $actor, context: ['fields' => array_keys($data)]);

            return $user;
        });
    }

    public function changeStatus(User $actor, string $id, UserStatus $next, ?string $reason): User
    {
        return Tx::run(function () use ($actor, $id, $next, $reason) {
            $tenant = $this->lockUsableTenant($actor);
            $user = $this->find($actor, $id, lock: true);
            $this->assertCovers($actor, $user->role);

            $previous = $user->status;
            if (! $previous->canBecome($next) || ($next === UserStatus::Active && $user->activated_at === null)) {
                throw new ApiException(409, 'INVALID_STATUS_TRANSITION', "Ce changement de statut n'est pas autorisé.");
            }
            if ($previous === UserStatus::Active) {
                $this->assertNotLastAdmin($user);
            }
            // Un compte suspendu occupe déjà sa place ; on refuse seulement si le quota est dépassé.
            if ($next === UserStatus::Active && self::usedSeats($tenant) > $tenant->currentSubscription()->max_users) {
                throw new ApiException(409, 'USER_LIMIT_REACHED', "Le nombre maximal d'utilisateurs de l'abonnement est dépassé.");
            }

            $user->update(['status' => $next]);
            if ($next !== UserStatus::Active) {
                $this->sessions->revokeAll($user, 'ACCOUNT_'.$next->value);
                $this->sessions->revokeTokens($user, Purpose::Invitation);
                $this->sessions->revokeTokens($user, Purpose::PasswordReset);
            }
            Audit::log('ACCOUNT_STATUS_CHANGED', $user, $actor, context: [
                'from' => $previous->value, 'to' => $next->value, 'reason' => $reason,
            ]);

            return $user;
        });
    }

    public function changeRole(User $actor, string $id, string $roleId): User
    {
        return Tx::run(function () use ($actor, $id, $roleId) {
            $this->lockUsableTenant($actor);
            $user = $this->find($actor, $id, lock: true);
            $role = $this->assignableRole($actor, $roleId);
            $this->assertCovers($actor, $user->role);

            if ($user->status === UserStatus::Deactivated || $user->role_id === $role->id) {
                throw new ApiException(409, 'INVALID_ROLE_TRANSITION', "Ce changement de rôle n'est pas autorisé.");
            }
            if ($role->code !== Role::TENANT_ADMIN && $user->status === UserStatus::Active) {
                $this->assertNotLastAdmin($user);
            }

            $previous = $user->role->code;
            $user->update(['role_id' => $role->id]);
            $user->setRelation('role', $role);
            $this->sessions->revokeAll($user, 'ROLE_CHANGED');
            Audit::log('ACCOUNT_ROLE_CHANGED', $user, $actor, context: ['from' => $previous, 'to' => $role->code]);

            return $user;
        });
    }

    public function resendInvitation(User $actor, string $id): SecurityToken
    {
        $this->find($actor, $id);
        Throttle::hit('invite:'.$id, config('lesnormes.limits.invitation_resend'));

        return Tx::run(function () use ($actor, $id) {
            $this->lockUsableTenant($actor);
            $user = $this->find($actor, $id, lock: true);
            if ($user->status !== UserStatus::Pending) {
                throw new ApiException(409, 'ACCOUNT_NOT_PENDING', "Ce compte n'est pas en attente d'activation.");
            }
            $token = $this->invite($user);
            Audit::log('INVITATION_RESENT', $user, $actor);

            return $token;
        });
    }

    /** Révoque les invitations précédentes et en planifie une nouvelle. À appeler dans une transaction. */
    public function invite(User $user, string $template = 'invitation'): SecurityToken
    {
        return $this->issueToken($user, Purpose::Invitation, config('lesnormes.invitation_ttl'), $template);
    }

    public function issueToken(User $user, Purpose $purpose, int $ttl, string $template): SecurityToken
    {
        $this->sessions->revokeTokens($user, $purpose);
        $secret = Secrets::token();
        $token = SecurityToken::create([
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'purpose' => $purpose,
            'token_hash' => Secrets::hash($secret),
            'delivery_status' => 'QUEUED',
            'expires_at' => now()->addSeconds($ttl),
        ]);
        SendSecurityMail::dispatch($user->id, $template, $secret, $token->id);

        return $token;
    }

    /** Compte de l'entreprise de l'appelant ; un compte d'une autre entreprise est « introuvable ». */
    public function find(User $actor, string $id, bool $lock = false): User
    {
        $user = User::with('role', 'tenant')->where('tenant_id', $actor->tenant_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        if ($user === null) {
            if (User::whereKey($id)->exists()) {
                Audit::crossTenant('user', $id);
            }
            throw ApiException::notFound();
        }

        return $user;
    }

    /** Les comptes en attente et suspendus occupent une place ; les désactivés, non. */
    public static function usedSeats(Tenant $tenant): int
    {
        return $tenant->users()->where('status', '!=', UserStatus::Deactivated)->count();
    }

    /** Verrou unique par entreprise : quotas et « dernier administrateur » restent justes en concurrence. */
    private function lockUsableTenant(User $actor): Tenant
    {
        $tenant = Tenant::lockForUpdate()->findOrFail($actor->tenant_id);
        Subscription::where('tenant_id', $tenant->id)->lockForUpdate()->get(['id']);
        AccessPolicy::assertTenant($tenant);

        return $tenant;
    }

    private function assignableRole(User $actor, string $roleId): Role
    {
        $role = Role::find($roleId);
        if ($role === null || $role->tenant_id !== $actor->tenant_id) {
            if ($role) {
                Audit::crossTenant('role', $roleId);
            }
            throw ApiException::invalid('role_id', "Ce rôle n'existe pas dans votre entreprise.");
        }
        if ($role->code === Role::SUPER_ADMIN) {
            throw ApiException::forbidden('ROLE_NOT_ASSIGNABLE', 'Vous ne pouvez pas attribuer ce rôle.');
        }
        $this->assertCovers($actor, $role);

        return $role;
    }

    private function assertCovers(User $actor, Role $role): void
    {
        if (! $actor->covers($role)) {
            throw ApiException::forbidden('ROLE_NOT_ASSIGNABLE', 'Ce rôle dépasse vos droits.');
        }
    }

    private function assertEmployee(User $actor, ?string $id): void
    {
        if ($id === null) {
            return;
        }
        $employee = Employee::find($id);
        if ($employee === null || $employee->tenant_id !== $actor->tenant_id) {
            if ($employee) {
                Audit::crossTenant('employee', $id);
            }
            throw ApiException::invalid('employee_id', "Cet employé n'existe pas dans votre entreprise.");
        }
    }

    private function assertNotLastAdmin(User $user): void
    {
        if ($user->role->code !== Role::TENANT_ADMIN) {
            return;
        }
        $others = User::where('tenant_id', $user->tenant_id)->whereKeyNot($user->id)
            ->where('role_id', $user->role_id)->where('status', UserStatus::Active)->exists();
        if (! $others) {
            throw new ApiException(409, 'LAST_ADMIN', "L'entreprise doit conserver au moins un administrateur actif.");
        }
    }

    public static function emailTaken(): ApiException
    {
        return new ApiException(409, 'EMAIL_ALREADY_USED', 'Un compte existe déjà avec cet email.');
    }
}
