<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($this->route('department')->id)],
            'code' => ['nullable', 'string', 'max:255', Rule::unique('departments', 'code')->ignore($this->route('department')->id)],
            'description' => ['nullable', 'string'],
        ];
    }
}
