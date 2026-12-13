@extends('layouts.app')

@section('title', 'WordPress')

@section('content')
    @include('partials.task-list', ['tasks' => $tasks, 'heading' => 'WordPress installs'])

    <div class="panel">
        <h2>Install WordPress</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">
                Create a website first. The site folder must be empty, except for the default page.
            </p>
        @else
            <form method="POST" action="{{ route('wordpress.store') }}">
                @csrf
                <div class="field">
                    <label style="max-width:240px">
                        Website
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}">{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Site title
                        <input type="text" name="title" value="{{ old('title') }}" required maxlength="200">
                    </label>
                    <label>
                        Admin email
                        <input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required>
                    </label>
                    <button type="submit" class="btn">Install WordPress</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    The panel creates a database, downloads WordPress and finishes the install.
                    The task runs in the background and needs an empty site folder.
                </p>
            </form>
        @endif
    </div>
@endsection
