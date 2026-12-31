<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Http\Requests\ChangeRoleRequest;
use App\Http\Requests\ChangeStatusRequest;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\EmptyRequest;
use App\Http\Requests\ListUsersRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\SecurityToken;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;

class UserController
{
    public function __construct(private AccountService $accounts) {}

    public function store(CreateUserRequest $request): JsonResponse
    {
        $user = $this->accounts->create($request->user(), $request->validated());
        $invitation = SecurityToken::where('user_id', $user->id)->latest()->firstOrFail();

        return response()->json(['data' => [
            ...(new UserResource($user->refresh()))->resolve(),
            'invitation' => $this->invitation($invitation),
        ]], 201);
    }

    public function index(ListUsersRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = User::with('role')->where('tenant_id', $request->user()->tenant_id)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['role_id'] ?? null, fn ($q, $role) => $q->where('role_id', $role))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
                $q->where(function ($q) use ($like) {
                    foreach (['first_name', 'last_name', 'middle_name', 'email'] as $column) {
                        $q->orWhereRaw("LOWER($column) LIKE ? ESCAPE '!'", [$like]);
                    }
                });
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(perPage: (int) ($filters['limit'] ?? 20), page: (int) ($filters['page'] ?? 1));

        return response()->json([
            'data' => UserResource::collection($page->getCollection())->resolve(),
            'meta' => Pagination::meta($page),
        ]);
    }

    public function show(EmptyRequest $request, string $id): JsonResponse
    {
        return $this->user($this->accounts->find($request->user(), $id));
    }

    public function update(UpdateUserRequest $request, string $id): JsonResponse
    {
        return $this->user($this->accounts->update($request->user(), $id, $request->validated()));
    }

    public function changeStatus(ChangeStatusRequest $request, string $id): JsonResponse
    {
        return $this->user($this->accounts->changeStatus($request->user(), $id,
            UserStatus::from($request->validated('status')), $request->validated('reason')));
    }

    public function changeRole(ChangeRoleRequest $request, string $id): JsonResponse
    {
        return $this->user($this->accounts->changeRole($request->user(), $id, $request->validated('role_id')));
    }

    public function resendInvitation(EmptyRequest $request, string $id): JsonResponse
    {
        $token = $this->accounts->resendInvitation($request->user(), $id);

        return response()->json(['data' => ['invitation' => $this->invitation($token->refresh())]], 202);
    }

    private function user(User $user): JsonResponse
    {
        return response()->json(['data' => (new UserResource($user))->resolve()]);
    }

    /** @return array<string, mixed> */
    private function invitation(SecurityToken $token): array
    {
        return ['status' => $token->delivery_status, 'expires_at' => $token->expires_at];
    }
}
