<?php

namespace App\Http\Requests;

use App\Services\AcademicPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[a-z][a-z0-9_-]*$/', Rule::unique('roles', 'code')->ignore($this->route('id'))],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:250'],
            'scope' => ['required', 'in:admin,docente,padre'],
            'icon' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'active' => ['required', 'boolean'],
            'permissions' => ['sometimes', 'nullable', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['string'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $permissions = $this->input('permissions');
            if (! is_array($permissions) || ! is_string($this->input('scope'))) {
                return;
            }
            $allowed = app(AcademicPermissions::class)->matrix($this->input('scope'));
            foreach ($permissions as $module => $actions) {
                if (! is_array($actions) || ! isset($allowed[$module]) || collect($actions)->contains(fn ($action) => ! in_array($action, $allowed[$module], true))) {
                    $validator->errors()->add('permissions', 'Selecciona permisos que correspondan al alcance del rol.');
                    break;
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'El código debe comenzar con una letra y usar solo minúsculas, números, guion o guion bajo.',
            'unique' => 'Ya existe un rol con ese código.',
            'required' => 'El campo :attribute es obligatorio.',
        ];
    }
}
