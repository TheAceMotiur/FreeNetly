<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleFeedback;
use App\Models\KbSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KbController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $articles = Article::where('is_published', true)
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('title', 'like', $like)->orWhere('body', 'like', $like)))
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        if ($q !== '') {
            // Search stats help the team see what customers look for and what is missing.
            try {
                KbSearch::create([
                    'query' => mb_substr($q, 0, 190),
                    'results' => $articles->count(),
                ]);
            } catch (\Throwable) {
                // Stats must never break the help center.
            }
        }

        return view('kb.index', [
            'articles' => $articles,
            'grouped' => $articles->groupBy('category'),
            'q' => $q,
        ]);
    }

    public function show(Request $request, Article $article): View
    {
        abort_unless($article->is_published, 404);

        $related = Article::where('is_published', true)
            ->where('category', $article->category)
            ->where('id', '!=', $article->id)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->take(6)
            ->get();

        $helpful = ArticleFeedback::where('article_id', $article->id)->where('helpful', true)->count();
        $total = ArticleFeedback::where('article_id', $article->id)->count();

        return view('kb.show', [
            'article' => $article,
            'related' => $related,
            'helpful' => $helpful,
            'totalVotes' => $total,
            'hasVoted' => $request->session()->has('article_vote_'.$article->id),
        ]);
    }

    public function feedback(Request $request, Article $article): RedirectResponse
    {
        abort_unless($article->is_published, 404);

        $data = $request->validate([
            'helpful' => ['required', 'boolean'],
        ]);

        if (! $request->session()->has('article_vote_'.$article->id)) {
            ArticleFeedback::create([
                'article_id' => $article->id,
                'user_id' => $request->user()?->id,
                'helpful' => (bool) $data['helpful'],
                'ip' => $request->ip(),
            ]);

            $request->session()->put('article_vote_'.$article->id, true);
        }

        return redirect()->route('kb.show', $article)
            ->with('status', 'Thank you. Your answer helps us improve the help center.');
    }
}
