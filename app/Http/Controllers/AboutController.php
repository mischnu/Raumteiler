<?php

namespace App\Http\Controllers;

use App\Support\About;
use Illuminate\Http\Request;
use Illuminate\Http\Response as TextResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Page "Über Raumteiler": credits, licenses and, for signed-in users, the version. */
class AboutController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('public/About', [
            // Not public: outdated installations should not be easy to find
            'version' => $request->user() ? ['number' => About::version(), 'revision' => About::revision()] : null,
            'sourceUrl' => config('app.source_url'),
            'packages' => About::packages()->map(fn (array $p) => collect($p)->only(['name', 'kind', 'license', 'url'])),
        ]);
    }

    public function licenses(): TextResponse
    {
        $line = str_repeat('=', 78);
        $text = About::packages()
            ->map(fn (array $p) => "{$line}\n{$p['name']} ({$p['license']})\n".($p['url'] ? "{$p['url']}\n" : '')."{$line}\n\n{$p['text']}\n")
            ->implode("\n\n");

        return response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
