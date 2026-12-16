<?php

namespace App\Http\Controllers;

use App\Models\ManagedDatabase;
use App\Services\ManagedDatabases;
use App\Services\PanelPorts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Single sign-on for phpMyAdmin. The panel writes one phpMyAdmin session file
 * and sets the matching cookie. The cookie lives five minutes and the session
 * file holds no panel login.
 *
 * An admin opens phpMyAdmin with the panel database login. Other users open
 * it with a temporary MariaDB user that can see only their own databases.
 */
class PhpMyAdminController extends Controller
{
    public function signon(Request $request, ManagedDatabases $manager): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null, 403);

        if ($user->isAdmin()) {
            $db = config('database.connections.mysql');

            return $this->startSession(
                $request,
                (string) $db['username'],
                (string) $db['password'],
                (string) $db['host'],
                (string) $db['port'],
            );
        }

        $databases = ManagedDatabase::where('user_id', $user->id)->orderBy('name')->pluck('name')->all();

        if ($databases === []) {
            return redirect()->route('databases.index')
                ->with('error', 'Create a database first. phpMyAdmin opens with your database user.');
        }

        try {
            $credentials = $manager->phpMyAdminCredentials($user->id, $databases);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('databases.index')
                ->with('error', 'phpMyAdmin could not sign in with your database user. Check that MariaDB runs, then try again.');
        }

        $db = config('database.connections.mysql');

        return $this->startSession(
            $request,
            $credentials['username'],
            $credentials['password'],
            (string) $db['host'],
            (string) $db['port'],
        );
    }

    private function startSession(Request $request, string $username, string $password, string $host, string $port): RedirectResponse
    {
        $id = bin2hex(random_bytes(16));
        $path = rtrim((string) (ini_get('session.save_path') ?: sys_get_temp_dir()), '/');

        if (! is_dir($path) || ! is_writable($path)) {
            return redirect($this->panelUrl($request, '/phpmyadmin/index.php'))
                ->with('error', 'phpMyAdmin cannot store a session file.');
        }

        // PHP session format: name|serialized-value. serialize() already ends
        // strings and numbers with a semicolon.
        $data = 'PMA_single_signon_user|'.serialize($username)
            .'PMA_single_signon_password|'.serialize($password)
            .'PMA_single_signon_host|'.serialize($host)
            .'PMA_single_signon_port|'.serialize($port);

        $file = $path.'/sess_'.$id;

        if (file_put_contents($file, $data) === false) {
            return redirect($this->panelUrl($request, '/phpmyadmin/index.php'))
                ->with('error', 'phpMyAdmin cannot store a session file.');
        }

        @chmod($file, 0600);

        $response = redirect($this->panelUrl($request, '/phpmyadmin/index.php?server=2'));
        $response->headers->setCookie(cookie('SignonSession', $id, 5, '/', null, true, true, false, 'lax'));

        return $response;
    }

    /**
     * Keep phpMyAdmin on the panel port that runs the sign-on.
     */
    private function panelUrl(Request $request, string $path): string
    {
        return PanelPorts::isAdminPort($request)
            ? PanelPorts::adminUrl($request, $path)
            : PanelPorts::userUrl($request, $path);
    }
}
