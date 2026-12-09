<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Reseller = 'reseller';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Reseller => 'Reseller',
            self::User => 'Account',
        };
    }

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

    public function isReseller(): bool
    {
        return $this === self::Reseller;
    }

    /**
     * A reseller and an administrator may create client accounts.
     */
    public function canCreateClients(): bool
    {
        return $this === self::Admin || $this === self::Reseller;
    }
}
