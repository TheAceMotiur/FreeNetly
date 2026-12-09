<?php

namespace App\Http\Requests;

use App\Enums\ResourceStatus;
use App\Services\StackManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DatabaseInstanceRequest extends FormRequest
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
            'name' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9_]+$/i',
                Rule::unique('database_instances', 'name')->ignore($this->route('database')),
            ],
            'engine' => ['required', Rule::in(app(StackManager::class)->databaseEngineValues())],
            'username' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/i'],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
            'charset' => ['required', 'string', Rule::in(config('panel.database_charsets'))],
            'status' => ['required', Rule::enum(ResourceStatus::class)],
        ];
    }
}
