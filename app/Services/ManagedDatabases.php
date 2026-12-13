<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates and drops MariaDB databases with a dedicated user per database.
 *
 * The panel's own MariaDB user has GRANT OPTION, so no root access is needed
 * and no shell command is used. Identifiers are checked twice: by the
 * controller and again here.
 */
class ManagedDatabases
{
    public function connection(): ConnectionInterface
    {
        return DB::connection(config('panel.database_connection'));
    }

    /**
     * Create a database and its user. Returns the generated password.
     */
    public function create(string $name): string
    {
        $this->assertIdentifier($name);

        $user = $this->username($name);
        $password = Str::password(24, symbols: false);
        $connection = $this->connection();
        $quotedPassword = $connection->getPdo()->quote($password);

        $connection->statement(
            "CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        $connection->statement(
            "CREATE USER `{$user}`@`localhost` IDENTIFIED BY {$quotedPassword}"
        );
        $connection->statement(
            "GRANT ALL PRIVILEGES ON `{$name}`.* TO `{$user}`@`localhost`"
        );
        $connection->statement('FLUSH PRIVILEGES');

        return $password;
    }

    public function drop(string $name, string $user): void
    {
        $this->assertIdentifier($name);
        $this->assertIdentifier($user);

        $connection = $this->connection();
        $connection->statement("DROP DATABASE IF EXISTS `{$name}`");
        $connection->statement("DROP USER IF EXISTS `{$user}`@`localhost`");
        $connection->statement('FLUSH PRIVILEGES');
    }

    /**
     * Give the database user a new password. The data stays. Returns the
     * password, because it is shown only once.
     */
    public function resetPassword(string $name): string
    {
        $this->assertIdentifier($name);

        $user = $this->username($name);
        $password = Str::password(24, symbols: false);
        $connection = $this->connection();
        $quotedPassword = $connection->getPdo()->quote($password);

        $connection->statement(
            "ALTER USER `{$user}`@`localhost` IDENTIFIED BY {$quotedPassword}"
        );
        $connection->statement('FLUSH PRIVILEGES');

        return $password;
    }

    public function username(string $name): string
    {
        return $name.'_u';
    }

    private function assertIdentifier(string $value): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,24}$/', $value) !== 1) {
            throw new InvalidArgumentException('Invalid database name.');
        }
    }
}
