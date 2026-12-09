<?php

namespace App\Enums;

enum DatabaseEngine: string
{
    case Mysql = 'mysql';
    case Mariadb = 'mariadb';

    public function label(): string
    {
        return match ($this) {
            self::Mysql => 'MySQL',
            self::Mariadb => 'MariaDB',
        };
    }

    public function tagline(): string
    {
        return match ($this) {
            self::Mysql => 'Oracle MySQL 8.x, the widest tooling and hosting compatibility',
            self::Mariadb => 'Drop-in MySQL replacement with extra storage engines and features',
        };
    }

    public function port(): int
    {
        return 3306;
    }

    public function serverBinary(): string
    {
        return match ($this) {
            self::Mysql => 'mysqld',
            self::Mariadb => 'mariadbd',
        };
    }

    public function createUserStatement(string $user, string $host, string $password, string $database): string
    {
        return sprintf(
            "CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n".
            "CREATE USER '%s'@'%s' IDENTIFIED BY '%s';\n".
            "GRANT ALL PRIVILEGES ON `%s`.* TO '%s'@'%s';\n".
            'FLUSH PRIVILEGES;',
            $database, $user, $host, $password, $database, $user, $host,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function options(): array
    {
        return array_map(static fn (self $engine): array => [
            'value' => $engine->value,
            'label' => $engine->label(),
            'tagline' => $engine->tagline(),
            'port' => $engine->port(),
            'serverBinary' => $engine->serverBinary(),
        ], self::cases());
    }
}
