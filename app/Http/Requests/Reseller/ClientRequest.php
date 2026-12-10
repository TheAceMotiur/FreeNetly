<?php

namespace App\Http\Requests\Reseller;

use App\Models\User;
use App\Services\SecurityGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isReseller();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $client = $this->route('client');
        $creating = ! $client instanceof User;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:254',
                Rule::unique('users', 'email')->ignore($client),
            ],
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:32',
                'regex:/^[a-z0-9]+$/i',
                Rule::unique('users', 'username'),
            ],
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
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'suspended' => ['boolean'],
            'limits' => ['array'],
            'limits.websites' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.databases' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.mailboxes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.ftp_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.disk_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }
}
