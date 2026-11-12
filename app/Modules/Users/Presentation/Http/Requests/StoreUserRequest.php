<?php

namespace App\Modules\Users\Presentation\Http\Requests;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(10)->letters()->numbers()],
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }
}
