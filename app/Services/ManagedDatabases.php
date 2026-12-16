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
    /**
     * The database privileges granted to a remote user or a phpMyAdmin sign-on
     * user. GRANT OPTION is not in this list, so the user cannot give access
     * to other accounts.
     */
    private const DATABASE_PRIVILEGES = 'SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER, CREATE TEMPORARY TABLES, LOCK TABLES, REFERENCES, CREATE VIEW, SHOW VIEW, TRIGGER, EVENT, EXECUTE';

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

    /**
     * Let the database user connect from a remote address. The panel makes a
     * separate password for that host. Returns the password.
     */
    public function addRemoteHost(string $name, string $host): string
    {
        $this->assertIdentifier($name);
        $this->assertRemoteHost($host);

        $user = $this->username($name);
        $password = Str::password(24, symbols: false);
        $connection = $this->connection();
        $pdo = $connection->getPdo();
        $quotedUser = $pdo->quote($user);
        $quotedHost = $pdo->quote($host);
        $quotedPassword = $pdo->quote($password);

        $connection->statement(
            "CREATE USER IF NOT EXISTS {$quotedUser}@{$quotedHost} IDENTIFIED BY {$quotedPassword}"
        );
        $connection->statement(
            "ALTER USER {$quotedUser}@{$quotedHost} IDENTIFIED BY {$quotedPassword}"
        );
        $connection->statement(
            'GRANT '.self::DATABASE_PRIVILEGES." ON `{$name}`.* TO {$quotedUser}@{$quotedHost}"
        );
        $connection->statement('FLUSH PRIVILEGES');

        return $password;
    }

    /**
     * Make a temporary MariaDB user for phpMyAdmin. It can open only the
     * databases of this panel account. The user is made again at every
     * sign-on, so old grants never stay behind.
     *
     * @param  list<string>  $databases
     * @return array{username: string, password: string}
     */
    public function phpMyAdminCredentials(int $userId, array $databases): array
    {
        $username = 'pma_'.$userId;
        $this->assertIdentifier($username);

        $password = Str::password(24, symbols: false);
        $connection = $this->connection();
        $pdo = $connection->getPdo();
        $quotedUser = $pdo->quote($username);
        $quotedPassword = $pdo->quote($password);

        $connection->statement("DROP USER IF EXISTS {$quotedUser}@'localhost'");
        $connection->statement("CREATE USER {$quotedUser}@'localhost' IDENTIFIED BY {$quotedPassword}");

        foreach (array_unique($databases) as $database) {
            $this->assertIdentifier($database);
            $connection->statement(
                'GRANT '.self::DATABASE_PRIVILEGES." ON `{$database}`.* TO {$quotedUser}@'localhost'"
            );
        }

        $connection->statement('FLUSH PRIVILEGES');

        return ['username' => $username, 'password' => $password];
    }

    /**
     * Remove the phpMyAdmin sign-on user of one panel account.
     */
    public function dropPhpMyAdminCredentials(int $userId): void
    {
        $username = 'pma_'.$userId;
        $this->assertIdentifier($username);

        $connection = $this->connection();
        $quotedUser = $connection->getPdo()->quote($username);
        $connection->statement("DROP USER IF EXISTS {$quotedUser}@'localhost'");
        $connection->statement('FLUSH PRIVILEGES');
    }

    public function dropRemoteHost(string $name, string $host): void
    {
        $this->assertIdentifier($name);
        $this->assertRemoteHost($host);

        $user = $this->username($name);
        $connection = $this->connection();
        $pdo = $connection->getPdo();
        $quotedUser = $pdo->quote($user);
        $quotedHost = $pdo->quote($host);

        $connection->statement("DROP USER IF EXISTS {$quotedUser}@{$quotedHost}");
        $connection->statement('FLUSH PRIVILEGES');
    }

    public function username(string $name): string
    {
        return $name.'_u';
    }

    public function isValidRemoteHost(string $host): bool
    {
        $host = strtolower(trim($host));

        // % alone means every address. Mixed wildcards are refused.
        if ($host === '%') {
            return true;
        }

        if ($host === '' || strlen($host) > 253) {
            return false;
        }

        if (in_array($host, ['localhost', '::1', '0.0.0.0', '::'], true) || str_starts_with($host, '127.')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        // A host name has letters, digits, dots and hyphens only. The _ and %
        // characters are wildcards in a MariaDB host and are not allowed here.
        return preg_match('/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host) === 1;
    }

    private function assertIdentifier(string $value): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,24}$/', $value) !== 1) {
            throw new InvalidArgumentException('Invalid database name.');
        }
    }

    private function assertRemoteHost(string $host): void
    {
        if (! $this->isValidRemoteHost($host)) {
            throw new InvalidArgumentException('Invalid remote host.');
        }
    }
}
