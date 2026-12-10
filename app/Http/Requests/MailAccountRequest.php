<?php

namespace App\Http\Requests;

use App\Enums\ResourceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'forwarder' => ['boolean'],
            'autoresponder' => ['nullable', 'string', 'max:2000'],
            'autoresponder_subject' => ['nullable', 'string', 'max:150'],
            'spam_filter' => ['boolean'],
            'status' => ['required', Rule::enum(ResourceStatus::class)],
        ];
    }

    /**
     * A forward-only alias has no mailbox, so it must name where its mail goes.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->boolean('forwarder') && blank($this->input('forward_to'))) {
                $validator->errors()->add('forward_to', 'A forward-only alias needs an address to send mail to.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }
}
