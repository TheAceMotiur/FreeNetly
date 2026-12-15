<?php

namespace App\Http\Controllers;

use App\Services\PanelPorts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin single sign-on for phpMyAdmin. The panel writes one phpMyAdmin session
 * file with the panel database login and sets the matching cookie. The cookie
 * lives five minutes and the session file holds no panel login.
 */
class PhpMyAdminController extends Controller
{
    public function signon(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Only an admin may open every database.
        abort_unless($user?->isAdmin(), 403);

        $db = config('database.connections.mysql');
        $id = bin2hex(random_bytes(16));
        $path = rtrim((string) (ini_get('session.save_path') ?: sys_get_temp_dir()), '/');

        if (! is_dir($path) || ! is_writable($path)) {
            return redirect($this->panelUrl($request, '/phpmyadmin/index.php'))
                ->with('error', 'phpMyAdmin cannot store a session file.');
        }

        // PHP session format: name|serialized-value. serialize() already ends
        // strings and numbers with a semicolon.
        $data = 'PMA_single_signon_user|'.serialize($db['username'])
            .'PMA_single_signon_password|'.serialize($db['password'])
            .'PMA_single_signon_host|'.serialize($db['host'])
            .'PMA_single_signon_port|'.serialize((string) $db['port']);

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
