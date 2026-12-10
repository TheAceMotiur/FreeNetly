<?php

namespace App\Services;

use App\Models\GitDeployment;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pull-to-deploy. The panel stores the repository and branch, then queues one
 * command. A webhook from the repository starts the same command.
 */
class GitDeploy
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    /**
     * @param  array{repo: string, branch?: string|null}  $data
     */
    public function connect(Website $website, User $actor, array $data): HostTask
    {
        $repo = trim((string) $data['repo']);

        if (preg_match('#^(https://|git@)#', $repo) !== 1) {
            throw ValidationException::withMessages(['repo' => 'Use an https or git@ repository address.']);
        }

        $branch = trim((string) ($data['branch'] ?? '')) ?: 'main';

        if (preg_match('/^[A-Za-z0-9._\/-]+$/', $branch) !== 1) {
            throw ValidationException::withMessages(['branch' => 'The branch name has an unsupported character.']);
        }

        $website->update([
            'git_repo' => $repo,
            'git_branch' => $branch,
            'git_webhook_secret' => $website->git_webhook_secret ?: Str::random(48),
        ]);

        return $this->tasks->queue($actor, 'git', 'Connect repository for '.$website->domain, $this->commands($website), $website);
    }

    /**
     * Point the site at another branch and check it out on the host.
     */
    public function switchBranch(Website $website, User $actor, string $branch): HostTask
    {
        if (! filled($website->git_repo)) {
            throw ValidationException::withMessages(['branch' => 'Connect a repository first.']);
        }

        $branch = trim($branch);

        if (preg_match('/^[A-Za-z0-9._\/-]+$/', $branch) !== 1) {
            throw ValidationException::withMessages(['branch' => 'The branch name has an unsupported character.']);
        }

        $previous = $website->git_branch;
        $website->update(['git_branch' => $branch]);
        $root = escapeshellarg($this->files->root($website));

        $task = $this->tasks->queue($actor, 'git', 'Switch '.$website->domain.' to branch '.$branch, [
            'cd '.$root,
            'git fetch --all',
            'git checkout -B '.escapeshellarg($branch).' '.escapeshellarg('origin/'.$branch),
            'git reset --hard '.escapeshellarg('origin/'.$branch),
        ], $website);

        app(Auditor::class)->record($actor, 'website.git_branch', $website, ['from' => $previous, 'to' => $branch]);

        return $task;
    }

    public function deploy(Website $website, User $actor): GitDeployment
    {
        if (! filled($website->git_repo)) {
            throw ValidationException::withMessages(['repo' => 'Connect a repository first.']);
        }

        $deployment = GitDeployment::query()->create([
            'website_id' => $website->id,
            'user_id' => $actor->id,
            'branch' => $website->git_branch,
            'status' => 'queued',
            'output' => 'Waiting for the host worker.',
            'created_at' => now(),
        ]);

        $task = $this->tasks->queue($actor, 'git', 'Deploy '.$website->git_branch.' to '.$website->domain, $this->commands($website), $website);
        $deployment->update(['output' => 'Host task #'.$task->id.' queued.']);

        return $deployment;
    }

    public function rollback(Website $website, User $actor, string $commit): GitDeployment
    {
        if (preg_match('/^[a-f0-9]{7,40}$/i', $commit) !== 1) {
            throw ValidationException::withMessages(['commit' => 'Use a commit hash from 7 to 40 characters.']);
        }

        $root = escapeshellarg($this->files->root($website));

        $deployment = GitDeployment::query()->create([
            'website_id' => $website->id,
            'user_id' => $actor->id,
            'commit' => $commit,
            'branch' => $website->git_branch,
            'status' => 'queued',
            'output' => 'Rollback queued.',
            'created_at' => now(),
        ]);

        $this->tasks->queue($actor, 'git', 'Roll back '.$website->domain.' to '.$commit, [
            'cd '.$root,
            'git fetch --all',
            'git reset --hard '.$commit,
        ], $website);

        return $deployment;
    }

    public function webhook(Website $website, string $signature, string $body): GitDeployment
    {
        $secret = (string) $website->git_webhook_secret;

        if ($secret === '' || $signature === '') {
            throw ValidationException::withMessages(['signature' => 'This site has no repository secret.']);
        }

        $expected = 'sha256='.hash_hmac('sha256', $body, $secret);

        if (! hash_equals($expected, $signature)) {
            throw ValidationException::withMessages(['signature' => 'The webhook signature is not valid.']);
        }

        $deployment = GitDeployment::query()->create([
            'website_id' => $website->id,
            'user_id' => $website->user_id,
            'branch' => $website->git_branch,
            'status' => 'queued',
            'output' => 'Webhook received. Waiting for the host worker.',
            'created_at' => now(),
        ]);

        $this->tasks->queue(null, 'git', 'Webhook deploy for '.$website->domain, $this->commands($website), $website);

        return $deployment;
    }

    public function disconnect(Website $website): void
    {
        $website->update(['git_repo' => null, 'git_branch' => 'main', 'git_webhook_secret' => null]);
    }

    public function payload(Website $website): array
    {
        return [
            'repo' => $website->git_repo,
            'branch' => $website->git_branch,
            'webhookUrl' => $website->git_webhook_secret ? url('/webhooks/git/'.$website->domain) : null,
            'secret' => $website->git_webhook_secret,
            'deployments' => $website->gitDeployments()->limit(10)->get()->map(fn (GitDeployment $deployment): array => [
                'id' => $deployment->id,
                'commit' => $deployment->commit,
                'branch' => $deployment->branch,
                'status' => $deployment->status,
                'output' => $deployment->output,
                'at' => $deployment->created_at?->diffForHumans(),
            ])->values(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function commands(Website $website): array
    {
        $root = escapeshellarg($this->files->root($website));
        $repo = escapeshellarg((string) $website->git_repo);
        $branch = escapeshellarg((string) $website->git_branch);

        return [
            'cd '.$root,
            'test -d .git || git clone --branch '.$branch.' '.$repo.' .',
            'git fetch --all',
            'git reset --hard origin/'.trim((string) $website->git_branch),
            'git clean -fd',
        ];
    }
}
