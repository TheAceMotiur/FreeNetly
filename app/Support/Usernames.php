<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The login username of a hosting account.
 */
class Usernames
{
    public const REGEX = '/^[a-z][a-z0-9_-]{2,31}$/';

    public static function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    /**
     * @return list<mixed>
     */
    public static function rules(bool $required = true, ?int $ignoreId = null): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            'max:32',
            'regex:'.self::REGEX,
            Rule::unique('users', 'username')->ignore($ignoreId),
            function (string $attribute, mixed $value, Closure $fail): void {
                $name = strtolower((string) $value);

                if ($name === strtolower((string) config('panel.admin_user'))) {
                    $fail('This username is kept for the server admin.');

                    return;
                }

                if (User::where('system_username', $name)->exists()) {
                    $fail('This username is used by a server login.');
                }
            },
        ];
    }
}
