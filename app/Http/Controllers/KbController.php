<?php

namespace App\Http\Controllers;

use App\Models\Article;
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

        return view('kb.index', [
            'articles' => $articles,
            'grouped' => $articles->groupBy('category'),
            'q' => $q,
        ]);
    }

    public function show(Article $article): View
    {
        abort_unless($article->is_published, 404);

        $related = Article::where('is_published', true)
            ->where('category', $article->category)
            ->where('id', '!=', $article->id)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->take(6)
            ->get();

        return view('kb.show', [
            'article' => $article,
            'related' => $related,
        ]);
    }
}
