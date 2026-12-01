<?php

namespace App\Http\Controllers;

use App\Models\HelpArticleVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformHelpController
{
    public function index(): Response
    {
        return Inertia::render('help-publications', ['guides' => HelpArticleVersion::where('scope', 'global')->orderBy('title')->orderByDesc('version')
            ->get(['id', 'title', 'version', 'audience', 'sections', 'published_at'])]);
    }

    public function publish(Request $request, int $versionId): RedirectResponse
    {
        $guide = HelpArticleVersion::where('scope', 'global')->findOrFail($versionId);
        HelpArticleVersion::whereKey($guide->id)->whereNull('published_at')->update(['published_at' => now(), 'published_by' => $request->user()->id]);

        return to_route('platform.help.index');
    }
}
