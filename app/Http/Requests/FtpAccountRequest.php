<?php

namespace App\Http\Requests;

use App\Enums\ResourceStatus;
use App\Services\StackManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FtpAccountRequest extends FormRequest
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
            'username' => [
                'required',
                'string',
                'max:32',
                'regex:/^[a-z0-9._-]+$/i',
                Rule::unique('ftp_accounts', 'username')->ignore($this->route('ftpAccount')),
            ],
            'home_directory' => ['required', 'string', 'max:255', 'starts_with:/'],
            'protocol' => ['required', Rule::in(app(StackManager::class)->ftpProtocolValues())],
            'quota_mb' => ['required', 'integer', 'between:0,1024000'],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
            'status' => ['required', Rule::enum(ResourceStatus::class)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => strtolower(trim((string) $this->input('username'))),
            'home_directory' => rtrim(trim((string) $this->input('home_directory'))),
        ]);
    }
}
