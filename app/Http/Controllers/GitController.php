<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\Audit;
use App\Services\PanelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Git deployment for websites. Each site has its own deploy key. A pull
 * updates the chosen folder of the site from a GitHub repository.
 */
class GitController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('git.index', [
            'websites' => Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('domain')
                ->get(),
        ]);
    }

    public function key(Request $request, Website $website, PanelHelper $helper): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        try {
            $key = $helper->run('git:key', $website->domain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The deploy key could not be shown: '.$exception->getMessage());
        }

        return redirect()->route('git.index')
            ->with('deploy_key', ['domain' => $website->domain, 'key' => trim($key)])
            ->with('status', 'The deploy key of '.$website->domain.' is ready. Add it to GitHub as a read-only deploy key.');
    }

    public function deploy(Request $request, Website $website, PanelHelper $helper): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'git_repo' => ['required', 'string', 'max:200', 'regex:#^(git@github\.com:[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\.git|https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\.git)$#'],
            'git_branch' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'git_folder' => ['required', 'string', 'max:150', 'regex:/^[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)*$/'],
        ]);

        if (str_contains($data['git_branch'], '..') || str_contains($data['git_folder'], '..')) {
            return back()->withInput()->withErrors(['git_branch' => 'The branch and the folder cannot hold two dots.']);
        }

        try {
            $result = $helper->run('git:pull', $website->domain, $data['git_repo'], $data['git_branch'], $data['git_folder']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The deployment failed: '.$exception->getMessage());
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", $result))));
        $commit = (string) end($lines);

        $website->update([
            'git_repo' => $data['git_repo'],
            'git_branch' => $data['git_branch'],
            'git_folder' => $data['git_folder'],
            'git_commit' => $commit !== '' ? $commit : null,
            'git_deployed_at' => now(),
        ]);

        Audit::log('site.git', 'Deployed '.$website->domain.' from '.$data['git_repo'].' ('.$data['git_branch'].')');

        return redirect()->route('git.index')
            ->with('status', 'The site '.$website->domain.' is deployed from '.$data['git_repo'].'. Commit: '.($commit ?: 'unknown').'.');
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }
}
