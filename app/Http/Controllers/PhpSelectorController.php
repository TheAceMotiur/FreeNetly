<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\Audit;
use App\Services\PhpExtensions;
use App\Services\PhpVersions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class PhpSelectorController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $websites = Website::with('user')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        foreach ($websites as $website) {
            $website->setAttribute('php_extension_options', PhpExtensions::details((string) $website->php_version));
        }

        return view('php-selector.index', [
            'websites' => $websites,
            'phpVersions' => PhpVersions::available(),
            'adminPanel' => $request->routeIs('admin.php-selector.*'),
        ]);
    }

    public function update(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $versions = PhpVersions::available();

        $data = $request->validate([
            'php_version' => ['required', 'string', 'in:'.implode(',', $versions)],
            'php_memory_mb' => ['required', 'integer', 'min:64', 'max:2048'],
            'php_max_execution' => ['required', 'integer', 'min:30', 'max:900'],
            'php_upload_mb' => ['required', 'integer', 'min:1', 'max:512'],
            'php_max_children' => ['required', 'integer', 'min:1', 'max:32'],
            'php_extensions_mode' => ['required', 'in:default,custom'],
            'php_extensions' => ['nullable', 'array'],
            'php_extensions.*' => ['string', 'distinct', 'max:40', 'regex:'.PhpExtensions::NAME_REGEX],
        ]);

        $extensions = null;

        if ($data['php_extensions_mode'] === 'custom') {
            $selected = array_values(array_unique(array_map(
                'strval',
                (array) ($data['php_extensions'] ?? []),
            )));

            $missing = array_values(array_filter(
                $selected,
                fn (string $name): bool => ! PhpExtensions::supports($data['php_version'], $name),
            ));

            if ($missing !== []) {
                return back()->withInput()->withErrors([
                    'php_extensions' => 'PHP '.$data['php_version'].' does not have these extensions: '
                        .implode(', ', $missing).'. Remove them or pick another PHP version.',
                ]);
            }

            $extensions = $selected;
        }

        try {
            $sites->configurePhp(
                $website->domain,
                $data['php_version'],
                (int) $data['php_memory_mb'],
                (int) $data['php_max_execution'],
                (int) $data['php_upload_mb'],
                (int) $data['php_max_children'],
                $extensions,
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Could not save the PHP settings: '.$exception->getMessage());
        }

        $website->update([
            'php_version' => $data['php_version'],
            'php_memory_mb' => (int) $data['php_memory_mb'],
            'php_max_execution' => (int) $data['php_max_execution'],
            'php_upload_mb' => (int) $data['php_upload_mb'],
            'php_max_children' => (int) $data['php_max_children'],
            'php_extensions' => $extensions,
        ]);

        $extensionNote = $extensions === null
            ? 'server default extensions'
            : ($extensions === [] ? 'custom extensions: none' : 'extensions: '.implode(', ', $extensions));

        Audit::log(
            'site.php-selector',
            'Changed PHP of '.$website->domain.' to '.$data['php_version'].' ('.$extensionNote.')',
        );

        $route = $request->routeIs('admin.php-selector.*')
            ? 'admin.php-selector.index'
            : 'php-selector.index';

        return redirect()->route($route)
            ->with('status', "The PHP settings of {$website->domain} are saved. It uses PHP {$data['php_version']}.");
    }

    /**
     * An account may only change its own sites.
     */
    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }
}
