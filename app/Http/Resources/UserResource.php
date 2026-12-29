<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Liste explicite des champs exposés : aucun secret. */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'middle_name' => $this->middle_name,
            'email' => $this->email,
            'phone_number' => $this->phone_number,
            'employee_id' => $this->employee_id,
            'status' => $this->status->value,
            'role' => ['id' => $this->role->id, 'code' => $this->role->code, 'name' => $this->role->name],
            'two_factor_enabled' => $this->two_factor_enabled,
            'last_login_at' => $this->last_login_at,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
