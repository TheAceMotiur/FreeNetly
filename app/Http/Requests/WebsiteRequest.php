<?php

namespace App\Http\Requests;

use App\Enums\ResourceStatus;
use App\Services\StackManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebsiteRequest extends FormRequest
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
            'domain' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?!-)[a-z0-9-]{1,63}(\.[a-z0-9-]{1,63})+$/i',
                Rule::unique('websites', 'domain')->ignore($this->route('website')),
            ],
            'document_root' => ['required', 'string', 'max:255', 'starts_with:/'],
            'php_version' => ['required', 'string', Rule::in(app(StackManager::class)->phpVersions())],
            'port' => ['required', 'integer', 'between:1,65535'],
            'ssl_enabled' => ['boolean'],
            'force_https' => ['boolean'],
            'gzip_enabled' => ['boolean'],
            'status' => ['required', Rule::enum(ResourceStatus::class)],
            'owner' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $domain = strtolower(trim((string) $this->input('domain')));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
        $domain = rtrim(explode('/', $domain)[0], '.');
        $documentRoot = trim((string) $this->input('document_root'));

        $this->merge([
            'domain' => $domain,
            'document_root' => $documentRoot !== ''
                ? rtrim($documentRoot, '/')
                : '/var/www/'.$domain.'/public_html',
        ]);
    }
}
