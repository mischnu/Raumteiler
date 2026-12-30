<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Steuert, ob Suchmaschinen Seiten aufnehmen dürfen (Header X-Robots-Tag).
 *
 * SEARCH_INDEXING=false (Standard, z. B. für Demo-Seiten): alles „noindex“.
 * SEARCH_INDEXING=true: nur die öffentlichen Inhaltsseiten dürfen in die Suche,
 * Login, Admin- und alle internen Seiten bleiben immer „noindex“.
 *
 * Bewusst kein Sperren per robots.txt – sonst sehen Crawler das „noindex“ nicht.
 */
class SearchIndexing
{
    /** Öffentliche Seiten, die bei SEARCH_INDEXING=true in Suchmaschinen dürfen. */
    public const INDEXABLE_ROUTES = ['home', 'public.request', 'pages.show', 'pages.room', 'pages.club', 'imprint', 'privacy'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->indexable($request, $response)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    private function indexable(Request $request, Response $response): bool
    {
        return config('app.search_indexing')
            && $request->isMethod('GET')
            && $response->isSuccessful()
            && in_array($request->route()?->getName(), self::INDEXABLE_ROUTES, true);
    }
}
