@extends($layout)

@section('title', 'Mailing Lists')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'lists'])

    <div class="panel">
        <h2>Add a mailing list</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            One address sends mail to every member of the list. A member can be a mailbox of
            this server or an address on another server.
        </p>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:14px;margin:0">Add a website first. A mailing list needs a domain.</p>
        @else
            <form method="POST" action="{{ route($prefix.'.lists.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Domain
                        <select name="website_id" required>
                            @foreach ($websites as $website)
                                <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>
                                    {{ $website->domain }}@if ($prefix === 'admin.mail' && $website->user) ({{ $website->user->email }})@endif
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        List name
                        <input type="text" name="local" value="{{ old('local') }}" placeholder="news" required>
                    </label>
                    <button type="submit" class="btn">Create mailing list</button>
                </div>
            </form>
        @endif
    </div>

    <div class="panel" id="lists">
        <h2>Mailing lists ({{ $lists->count() }})</h2>

        @forelse ($lists as $list)
            <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                <div class="mail-page-head" style="margin-bottom:8px">
                    <div>
                        <strong>{{ $list->address }}</strong>
                        @if ($list->active)
                            <span class="badge ok">on</span>
                        @else
                            <span class="badge off">off</span>
                        @endif
                        <span class="muted" style="font-size:12px">{{ $list->members->count() }} member(s)</span>
                    </div>
                    <form method="POST" action="{{ route($prefix.'.lists.destroy', $list) }}" class="inline"
                          onsubmit="return confirm('Remove the mailing list {{ $list->address }}?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn danger small">Remove list</button>
                    </form>
                </div>

                @if ($list->members->isNotEmpty())
                    <div style="margin:6px 0 10px">
                        @foreach ($list->members as $member)
                            <span class="badge ok" style="margin:0 6px 6px 0">
                                {{ $member->member }}
                                <form method="POST" action="{{ route($prefix.'.lists.members.destroy', $member) }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" style="background:none;border:0;color:inherit;cursor:pointer;padding:0 0 0 4px"
                                            aria-label="Remove member">×</button>
                                </form>
                            </span>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route($prefix.'.lists.members.store', $list) }}" class="field">
                    @csrf
                    <label>
                        Member address
                        <input type="email" name="member" placeholder="member@example.com" required>
                    </label>
                    <button type="submit" class="btn ghost small">Add member</button>
                </form>
            </div>
        @empty
            <p class="muted" style="font-size:14px;margin:0">No mailing lists yet.</p>
        @endforelse
    </div>
@endsection
