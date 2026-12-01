<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdministratorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        $requestedRole = $this->input('role');
        if (!in_array($requestedRole, ['superAdmin', 'Super-Admin'], true)) {
            return true;
        }

        $administrator = $this->route('administrator');
        $currentRoles = $administrator?->user?->getRoleNames()->all() ?? [];

        return count(array_intersect(['superAdmin', 'Super-Admin'], $currentRoles)) > 0
            || $this->user()?->can('manage system');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [];
    }
}
