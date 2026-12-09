<?php

namespace App\Http\Requests;

use App\Enums\ResourceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MailAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:254',
                Rule::unique('mail_accounts', 'email')->ignore($this->route('mailAccount')),
            ],
            'quota_mb' => ['required', 'integer', 'between:0,102400'],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
            'forward_to' => ['nullable', 'string', 'email', 'max:254'],
            'status' => ['required', Rule::enum(ResourceStatus::class)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }
}
