<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\SecurityGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:254',
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            'role' => ['required', Rule::enum(UserRole::class)],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'parent_id' => ['nullable', 'integer', 'exists:users,id'],
            'server_id' => ['nullable', 'integer', 'exists:servers,id'],
            'max_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'suspended' => ['boolean'],
            'password' => [
                $creating ? 'required' : 'nullable',
                'string',
                'min:8',
                'max:120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    $error = app(SecurityGuard::class)->passwordError($value);

                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'limits' => ['array'],
            'limits.websites' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.databases' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.mailboxes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.ftp_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.disk_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.bandwidth_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.inodes' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }
}
