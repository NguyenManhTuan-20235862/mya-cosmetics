<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\PublicCatalog;
use App\Services\PublicContentCache;
use Illuminate\Http\Request;

class StorefrontPostController extends Controller
{
    public function __construct(
        private readonly PublicCatalog $catalog,
        private readonly PublicContentCache $cache,
    ) {}

    private function published()
    {
        return Post::where('is_published', true)->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    private function post(Post $p, bool $full = false): array
    {
        return ['id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'excerpt' => $p->excerpt ?? '', 'published_at' => $p->published_at->toIso8601String(), 'thumbnail' => $this->catalog->image($p->thumbnail_path)] + ($full ? ['content' => $p->content] : []);
    }

    public function posts(Request $r)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $page = (int) $r->input('page', 1);

        return $this->cache->remember('posts', ['page' => $page], function () use ($page) {
            $p = $this->published()->select(['id', 'slug', 'title', 'excerpt', 'thumbnail_path', 'published_at'])->orderByDesc('published_at')->orderBy('id')->paginate(12, ['*'], 'page', $page);

            return ['data' => $p->getCollection()->map(fn ($p) => $this->post($p))->all(), 'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 12]];
        });
    }

    public function postDetail(string $slug)
    {
        return $this->cache->remember('posts', ['slug' => $slug], fn () => ['data' => $this->post($this->published()->where('slug', $slug)->firstOrFail(), true)]);
    }
}
