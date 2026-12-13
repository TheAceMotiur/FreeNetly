<?php

namespace App\Support;

/**
 * The password rule for every login the panel creates or changes.
 */
class Passwords
{
    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'min:12',
            'max:100',
            'regex:/[A-Za-z]/',
            'regex:/[0-9]/',
        ];
    }

    public static function message(): string
    {
        return 'Use at least 12 characters, with letters and numbers.';
    }
}
