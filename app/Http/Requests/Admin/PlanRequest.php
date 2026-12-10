<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlanRequest extends FormRequest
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
        return [
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('plans', 'name')->ignore($this->route('plan')),
            ],
            'notes' => ['nullable', 'string', 'max:200'],
            'limits' => ['array'],
            'limits.websites' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.databases' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.mailboxes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.ftp_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.disk_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.bandwidth_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.inodes' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'dns_template' => ['nullable', 'string', 'max:4000'],
            'is_reseller' => ['nullable', 'boolean'],
            'max_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
        ]);
    }
}
