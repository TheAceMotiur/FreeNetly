<?php

namespace App\Http\Controllers;

use App\Jobs\RunPanelTask;
use App\Models\ManagedDatabase;
use App\Models\PanelTask;
use App\Models\Website;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WordPressController extends Controller
{
    /**
     * The languages that WordPress can be installed in.
     *
     * @var array<string, string>
     */
    public const LOCALES = [
        'en_US' => 'English (United States)',
        'en_GB' => 'English (United Kingdom)',
        'de_DE' => 'Deutsch',
        'fr_FR' => 'Français',
        'es_ES' => 'Español',
        'it_IT' => 'Italiano',
        'pt_BR' => 'Português do Brasil',
        'nl_NL' => 'Nederlands',
        'pl_PL' => 'Polski',
        'ru_RU' => 'Русский',
        'tr_TR' => 'Türkçe',
        'id_ID' => 'Bahasa Indonesia',
        'hi_IN' => 'हिन्दी',
        'bn_BD' => 'বাংলা',
        'zh_CN' => '简体中文',
        'ja' => '日本語',
        'ar' => 'العربية',
        'ur_PK' => 'اردو',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $websites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        $installs = PanelTask::where('type', 'wordpress')
            ->where('status', PanelTask::STATUS_OK)
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->latest('finished_at')
            ->latest('id')
            ->get()
            ->unique(fn (PanelTask $task): int => (int) ($task->payload['website_id'] ?? 0))
            ->filter(fn (PanelTask $task): bool => $websites->contains('id', (int) ($task->payload['website_id'] ?? 0)))
            ->map(function (PanelTask $task) use ($websites): array {
                $site = $websites->firstWhere('id', (int) ($task->payload['website_id'] ?? 0));

                return [
                    'site' => $site,
                    'url' => $task->result['url'] ?? 'http://'.$site->domain.'/wp-admin',
                    'user' => $task->result['user'] ?? ($task->payload['admin_user'] ?? 'admin'),
                    'database' => $task->result['database'] ?? ($task->payload['name'] ?? ''),
                    'at' => $task->finished_at ?? $task->created_at,
                ];
            })
            ->values();

        return view('wordpress.index', [
            'websites' => $websites,
            'installs' => $installs,
            'tasks' => PanelTask::whereIn('type', ['wordpress', 'wordpress-uninstall'])
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->limit(5)
                ->get(),
            'locales' => self::LOCALES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'title' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'admin_user' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9._-]{3,30}$/'],
            'admin_password' => ['nullable', 'string', 'min:12', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'locale' => ['nullable', 'string', Rule::in(array_keys(self::LOCALES))],
            'table_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9_]+$/'],
            'noindex' => ['nullable', 'boolean'],
        ], [
            'admin_user.regex' => 'Use 3 to 30 lowercase letters, numbers, dots, dashes or underscores for the admin user.',
            'admin_password.min' => 'The admin password needs 12 characters or more.',
            'admin_password.regex' => 'The admin password needs letters and numbers.',
            'table_prefix.regex' => 'Use 1 to 12 letters, numbers or underscores for the table prefix.',
            'locale.in' => 'Choose one of the listed languages.',
        ]);

        $website = Website::findOrFail($data['website_id']);
        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);

        $owner = $website->user ?? $user;
        $package = $owner->package;

        if ($package !== null && ManagedDatabase::where('user_id', $owner->id)->count() >= $package->mysql_databases) {
            return back()->with('error', 'The package allows '.$package->mysql_databases.' MySQL databases.');
        }

        $slug = Str::lower(preg_replace('/[^a-z0-9]+/i', '_', $website->domain) ?? 'site');
        $name = 'wp_'.trim(substr($slug, 0, 14), '_').'_'.Str::lower(Str::random(4));
        $name = preg_match('/^[a-z][a-z0-9_]{1,24}$/', $name) === 1 ? $name : 'wp_site_'.Str::lower(Str::random(4));

        $adminUser = filled($data['admin_user'] ?? null) ? (string) $data['admin_user'] : 'admin';
        $locale = filled($data['locale'] ?? null) ? (string) $data['locale'] : 'en_US';
        $prefix = filled($data['table_prefix'] ?? null) ? (string) $data['table_prefix'] : 'wp_';
        $password = filled($data['admin_password'] ?? null)
            ? (string) $data['admin_password']
            : Str::password(16, symbols: false);
        $blogPublic = $request->boolean('noindex') ? 0 : 1;

        $task = PanelTask::create([
            'user_id' => $owner->id,
            'type' => 'wordpress',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => [
                'website_id' => $website->id,
                'title' => $data['title'],
                'email' => $data['email'],
                'name' => $name,
                'admin_user' => $adminUser,
                'admin_password' => $password,
                'locale' => $locale,
                'table_prefix' => $prefix,
                'blog_public' => $blogPublic,
            ],
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('wordpress.queue', 'Queued WordPress install on '.$website->domain);

        return back()->with('status', 'The WordPress install is queued. This page shows the login when it is done.');
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);

        $install = PanelTask::where('type', 'wordpress')
            ->where('status', PanelTask::STATUS_OK)
            ->where('user_id', $website->user_id)
            ->latest('finished_at')
            ->latest('id')
            ->get()
            ->first(fn (PanelTask $task): bool => (int) ($task->payload['website_id'] ?? 0) === $website->id);

        if ($install === null) {
            return back()->with('error', 'No WordPress install was found for '.$website->domain.'.');
        }

        $databaseName = (string) ($install->result['database'] ?? ($install->payload['name'] ?? ''));
        $database = $databaseName !== ''
            ? ManagedDatabase::where('name', $databaseName)->where('user_id', $website->user_id)->first()
            : null;

        $pending = PanelTask::where('type', 'wordpress-uninstall')
            ->whereIn('status', [PanelTask::STATUS_QUEUED, PanelTask::STATUS_RUNNING])
            ->get()
            ->contains(fn (PanelTask $task): bool => (int) ($task->payload['website_id'] ?? 0) === $website->id);

        if ($pending) {
            return back()->with('error', 'A WordPress uninstall is already queued for '.$website->domain.'.');
        }

        $task = PanelTask::create([
            'user_id' => $website->user_id,
            'type' => 'wordpress-uninstall',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => [
                'website_id' => $website->id,
                'database' => $database?->name ?? '',
                'database_user' => $database?->username ?? '',
            ],
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('wordpress.uninstall.queue', 'Queued WordPress removal on '.$website->domain);

        return back()->with('status', 'The WordPress uninstall is queued. This page shows the result when it is done.');
    }
}
