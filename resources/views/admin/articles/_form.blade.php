<div class="form-grid">
    <div class="field full">
        <label for="title">Title</label>
        <input id="title" type="text" name="title" value="{{ old('title', $article->title) }}" class="input" required maxlength="150" placeholder="How to point your domain to hosting">
        @error('title') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field">
        <label for="category">Category</label>
        <input id="category" type="text" name="category" value="{{ old('category', $article->category) }}" class="input" list="article-categories" maxlength="80" placeholder="General">
        <datalist id="article-categories">
            @foreach ($categories as $category)
                <option value="{{ $category }}"></option>
            @endforeach
        </datalist>
        <p class="hint">Articles are grouped by category on the help page.</p>
        @error('category') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field">
        <label for="sort_order">Sort order</label>
        <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', $article->sort_order ?? 0) }}" class="input" min="0" max="9999">
        <p class="hint">Low numbers come first.</p>
        @error('sort_order') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field full">
        <label for="body">Article text</label>
        <textarea id="body" name="body" class="input" rows="14" required maxlength="20000" placeholder="Write the answer here. Line breaks are kept.">{{ old('body', $article->body) }}</textarea>
        @error('body') <p class="error-text">{{ $message }}</p> @enderror
    </div>
    <div class="field full">
        <label class="check">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $article->is_published ?? true))> Published on the public help center
        </label>
    </div>
</div>
