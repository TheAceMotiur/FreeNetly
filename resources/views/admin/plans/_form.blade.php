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
