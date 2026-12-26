<div class="form-grid">
    <div class="field full">
        <label for="title">Title</label>
        <input id="title" type="text" name="title" value="{{ old('title', $announcement->title) }}" class="input" required maxlength="150" placeholder="Holiday support hours">
        @error('title') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field full">
        <label for="body">Message</label>
        <textarea id="body" name="body" class="input" rows="6" required maxlength="5000" placeholder="Write the announcement text here. Line breaks are kept.">{{ old('body', $announcement->body) }}</textarea>
        @error('body') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field">
        <label for="expires_at">Hide after (optional)</label>
        <input id="expires_at" type="date" name="expires_at" value="{{ old('expires_at', $announcement->expires_at?->format('Y-m-d')) }}" class="input">
        <p class="hint">The announcement hides itself after this date.</p>
        @error('expires_at') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field" style="align-self: end;">
        <label class="check">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $announcement->is_active ?? true))> Show on the website
        </label>
    </div>
</div>
