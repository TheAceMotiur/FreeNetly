@extends('layouts.app')

@section('title', 'Git deployment')

@section('content')
    @if (session('deploy_key'))
        @php($deployKey = session('deploy_key'))
        <div class="panel" style="border-color:#0f8a5f">
            <h2>Deploy key for {{ $deployKey['domain'] }}</h2>
            <p class="muted" style="font-size:13px;margin:0 0 10px">
                Add this public key to the GitHub repository under Settings, Deploy keys.
                Give it read access only. The private key stays on this server.
            </p>
            <p><code style="word-break:break-all;font-size:13px">{{ $deployKey['key'] }}</code></p>
        </div>
    @endif

    <div class="panel">
        <h2>Git deployment</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The panel pulls the chosen branch from a GitHub repository into a folder of the site.
            Use this to deploy a new version without FTP. The first pull makes a deploy key for the site.
        </p>

        @forelse ($websites as $website)
            <div class="panel" style="margin-bottom:12px">
                <h3 style="margin:0 0 8px">{{ $website->domain }}</h3>
                <p class="muted" style="font-size:12px;margin:0 0 10px">
                    @if ($website->git_repo)
                        Repository {{ $website->git_repo }} · branch {{ $website->git_branch }} · folder
                        <code>{{ $website->git_folder }}</code>
                        @if ($website->git_commit)
                            · last commit <code>{{ $website->git_commit }}</code>
                        @endif
                        @if ($website->git_deployed_at)
                            · deployed {{ $website->git_deployed_at->format('Y-m-d H:i') }}
                        @endif
                    @else
                        No repository is linked yet.
                    @endif
                </p>

                <form method="POST" action="{{ route('git.key', $website) }}" class="inline" style="margin-bottom:10px">
                    @csrf
                    <button type="submit" class="btn ghost small">Show deploy key</button>
                </form>

                <form method="POST" action="{{ route('git.deploy', $website) }}">
                    @csrf
                    <div class="field">
                        <label>
                            Repository
                            <input type="text" name="git_repo" value="{{ old('git_repo', $website->git_repo) }}"
                                   placeholder="git@github.com:owner/repo.git" required maxlength="200">
                        </label>
                        <label style="max-width:170px">
                            Branch
                            <input type="text" name="git_branch" value="{{ old('git_branch', $website->git_branch ?: 'main') }}" required maxlength="100">
                        </label>
                        <label style="max-width:170px">
                            Folder
                            <input type="text" name="git_folder" value="{{ old('git_folder', $website->git_folder ?: 'public_html') }}" required maxlength="150">
                        </label>
                        <button type="submit" class="btn">Save and deploy</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="muted" style="font-size:13px;margin:0">Create a website first.</p>
        @endforelse
    </div>
@endsection
