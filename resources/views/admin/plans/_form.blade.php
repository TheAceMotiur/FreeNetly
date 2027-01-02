@php
    $isEdit = $plan->exists;
    $action = $isEdit ? route('admin.plans.update', $plan) : route('admin.plans.store');
    $featuresText = old('features', implode("\n", $plan->features ?? []));
@endphp

<form method="POST" action="{{ $action }}" class="admin-card">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="form-grid">
        <div class="field">
            <label for="name">Plan name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $plan->name) }}" class="input" placeholder="e.g. Starter" required maxlength="100">
            @error('name') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="price">Price per month (USD)</label>
            <input id="price" type="number" name="price" value="{{ old('price', $plan->price) }}" class="input" placeholder="9.99" step="0.01" min="0" required>
            @error('price') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field full">
            <label for="tagline">Tagline</label>
            <input id="tagline" type="text" name="tagline" value="{{ old('tagline', $plan->tagline) }}" class="input" placeholder="Short line under the plan name" maxlength="160">
            @error('tagline') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field full">
            <label for="features">Features — one per line</label>
            <textarea id="features" name="features" class="textarea" placeholder="1 website&#10;10 GB NVMe storage&#10;Free SSL">{{ $featuresText }}</textarea>
            @error('features') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="whm_package">WHM / panel package</label>
            @if (($packages ?? collect())->isNotEmpty())
                <select id="whm_package" name="whm_package" class="select">
                    <option value="">— Not set —</option>
                    @foreach ($packages as $package)
                        <option value="{{ $package->name }}" @selected(old('whm_package', $plan->whm_package) === $package->name)>{{ $package->name }}</option>
                    @endforeach
                </select>
            @else
                <input id="whm_package" type="text" name="whm_package" value="{{ old('whm_package', $plan->whm_package) }}" class="input" maxlength="120" placeholder="e.g. starter">
            @endif
            <p class="hint">The package for new accounts on the server. <a href="{{ route('admin.integrations.index') }}" style="text-decoration: underline; text-underline-offset: 3px;">Sync packages from WHM in Integrations</a> first. When an order on this plan is paid, FreeNetly creates the account with this package.</p>
            @error('whm_package') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="server_group_id">Server group</label>
            @php $serverGroups = $serverGroups ?? collect(); @endphp
            <select id="server_group_id" name="server_group_id" class="select">
                <option value="">— Any server with free quota —</option>
                @foreach ($serverGroups as $group)
                    <option value="{{ $group->id }}" @selected((string) old('server_group_id', $plan->server_group_id) === (string) $group->id)>{{ $group->name }}@if (! $group->is_active) (off)@endif</option>
                @endforeach
            </select>
            <p class="hint">New accounts on this plan go to a server in this group with free quota. Leave "Any server" to use all active servers. Manage servers and quotas in <a href="{{ route('admin.servers.index') }}" style="text-decoration: underline; text-underline-offset: 3px;">Servers &amp; quotas</a>.</p>
            @error('server_group_id') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="polar_product_id">Polar product</label>
            @php
                $polarList = $polarProducts ?? [];
                $currentPolarId = (string) old('polar_product_id', $plan->polar_product_id);
                $listedPolarIds = array_column($polarList, 'id');
            @endphp
            @if ($polarList !== [])
                <select id="polar_product_id" name="polar_product_id" class="select">
                    <option value="">— Not linked —</option>
                    @if ($currentPolarId !== '' && ! in_array($currentPolarId, $listedPolarIds, true))
                        <option value="{{ $currentPolarId }}" selected>{{ $currentPolarId }} (current)</option>
                    @endif
                    @foreach ($polarList as $product)
                        <option value="{{ $product['id'] }}" @selected($currentPolarId === $product['id'])>{{ $product['name'] }}@if (! $product['recurring']) (one-time)@endif</option>
                    @endforeach
                </select>
            @else
                <input id="polar_product_id" type="text" name="polar_product_id" value="{{ $currentPolarId }}" class="input mono" maxlength="120" placeholder="00000000-0000-0000-0000-000000000000">
            @endif
            @if (! empty($polarError))
                <p class="hint">Polar products could not be loaded: {{ $polarError }}</p>
            @endif
            <p class="hint">Link this plan to a Polar product, or create one with the button on the edit page. Customers pay this plan through Polar.</p>
            @error('polar_product_id') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="sort_order">Sort order</label>
            <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', $plan->sort_order) }}" class="input" min="0" max="9999">
            <p class="hint">Lower numbers show first.</p>
            @error('sort_order') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label>Visibility</label>
            <label class="check" style="margin-top: 12px;">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $isEdit ? $plan->is_active : true))>
                Show this plan on the website
            </label>
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-light">{{ $isEdit ? 'Save changes' : 'Create plan' }}</button>
        <a href="{{ route('admin.plans.index') }}" class="btn btn-outline">Cancel</a>
    </div>
</form>
