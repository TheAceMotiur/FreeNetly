<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleFeedback;
use App\Models\KbSearch;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function index(): View
    {
        $topSearches = KbSearch::selectRaw('query, count(*) as total, min(results) as min_results')
            ->groupBy('query')
            ->orderByDesc('total')
            ->take(10)
            ->get();

        $noResultSearches = KbSearch::where('results', 0)
            ->latest('id')
            ->take(10)
            ->get(['query', 'created_at']);

        $feedback = ArticleFeedback::selectRaw('article_id, sum(case when helpful = 1 then 1 else 0 end) as yes_count, sum(case when helpful = 0 then 1 else 0 end) as no_count')
            ->groupBy('article_id')
            ->get()
            ->keyBy('article_id');

        return view('admin.articles.index', [
            'articles' => Article::orderBy('category')->orderBy('sort_order')->orderBy('title')->get(),
            'topSearches' => $topSearches,
            'noResultSearches' => $noResultSearches,
            'feedback' => $feedback,
        ]);
    }

    public function create(): View
    {
        return view('admin.articles.create', [
            'article' => new Article(['category' => 'General', 'is_published' => true, 'sort_order' => 0]),
            'categories' => $this->categories(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $article = Article::create($data);
        Activity::log('article.created', 'Created help article "'.$article->title.'"', ['article_id' => $article->id]);

        return redirect()->route('admin.articles.index')->with('status', 'Article "'.$article->title.'" created.');
    }

    public function edit(Article $article): View
    {
        return view('admin.articles.edit', [
            'article' => $article,
            'categories' => $this->categories(),
        ]);
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        $data = $this->validated($request, $article);
        $article->update($data);
        Activity::log('article.updated', 'Updated help article "'.$article->title.'"', ['article_id' => $article->id]);

        return redirect()->route('admin.articles.index')->with('status', 'Article "'.$article->title.'" saved.');
    }

    public function destroy(Article $article): RedirectResponse
    {
        $title = $article->title;
        $article->delete();
        Activity::log('article.deleted', 'Deleted help article "'.$title.'"');

        return back()->with('status', 'Article "'.$title.'" deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Article $article = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:20000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $category = trim((string) ($data['category'] ?? '')) ?: 'General';
        $base = Str::slug($data['title']) ?: 'article';
        $slug = $base;

        if ($article && $article->title === $data['title']) {
            $slug = $article->slug;
        } else {
            $counter = 2;

            while (Article::where('slug', $slug)->when($article, fn ($query) => $query->where('id', '!=', $article->id))->exists()) {
                $slug = $base.'-'.$counter;
                $counter++;
            }
        }

        return [
            'title' => $data['title'],
            'slug' => $slug,
            'category' => $category,
            'body' => $data['body'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_published' => $request->boolean('is_published'),
        ];
    }

    /**
     * @return list<string>
     */
    private function categories(): array
    {
        return Article::query()
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();
    }
}
