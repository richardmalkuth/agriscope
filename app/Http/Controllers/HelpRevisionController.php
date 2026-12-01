<?php

namespace App\Http\Controllers;

use App\Models\HelpArticleVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HelpRevisionController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->canDraftHelp($request->attributes->get('activeOrganization')), 403);
        $versions = HelpArticleVersion::where('scope', 'global')->orderBy('slug')->orderByDesc('version')
            ->get(['id', 'slug', 'title', 'version', 'audience', 'published_at', 'declined_at']);
        $guides = [];
        foreach ($versions->groupBy('slug') as $group) {
            $current = $group->firstWhere('published_at', '!=', null);
            if ($current) {
                $guides[] = $current->only('id', 'title', 'audience', 'version') + ['pending' => $group->contains(fn ($version) => ! $version->published_at && ! $version->declined_at)];
            }
        }

        return Inertia::render('help-revisions', ['guides' => $guides]);
    }

    private function publishedBase(Request $request, int $versionId): HelpArticleVersion
    {
        abort_unless($request->user()->canDraftHelp($request->attributes->get('activeOrganization')), 403);

        return HelpArticleVersion::where('scope', 'global')->whereNotNull('published_at')->findOrFail($versionId);
    }

    public function create(Request $request, int $versionId): Response
    {
        $base = $this->publishedBase($request, $versionId);
        abort_unless(HelpArticleVersion::published($base->slug, $base->audience)->value('id') === $base->id, 409);

        return Inertia::render('help-revision-create', ['guide' => $base->only('id', 'title', 'version', 'audience', 'sections')]);
    }

    public function store(Request $request, int $versionId): RedirectResponse
    {
        $base = $this->publishedBase($request, $versionId);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'sections' => ['required', 'array', 'list', 'size:'.count($base->sections)],
            'sections.*' => ['required', 'array:heading,body'],
            'sections.*.heading' => ['required', 'string', 'max:255', 'distinct'],
            'sections.*.body' => ['required', 'string', 'max:4000'],
        ]);
        $sections = [];
        foreach ($base->sections as $index => $section) {
            $sections[] = ['access' => $section['access'], 'heading' => $data['sections'][$index]['heading'], 'body' => $data['sections'][$index]['body']];
        }

        DB::transaction(function () use ($request, $base, $data, $sections) {
            $family = HelpArticleVersion::where('scope', 'global')->where('slug', $base->slug);
            (clone $family)->where('version', 1)->lockForUpdate()->firstOrFail();
            $pending = (clone $family)->whereNull('published_at')->whereNull('declined_at')->first();
            if ($pending) {
                if ($pending->drafted_by === $request->user()->id && $pending->title === $data['title'] && $pending->sections == $sections) {
                    return;
                }
                throw ValidationException::withMessages(['revision' => 'A revision of this guide is already awaiting review.']);
            }
            if (HelpArticleVersion::published($base->slug, $base->audience)->value('id') !== $base->id) {
                throw ValidationException::withMessages(['revision' => 'A newer version was published. Open the latest guide to draft your revision.']);
            }
            if ($base->title === $data['title'] && $base->sections == $sections) {
                throw ValidationException::withMessages(['revision' => 'Change the title or section text before submitting.']);
            }
            $draft = $base->replicate(['published_at', 'published_by']);
            $draft->version = $family->orderByDesc('version')->firstOrFail()->version + 1;
            $draft->title = $data['title'];
            $draft->sections = $sections;
            $draft->drafted_by = $request->user()->id;
            $draft->save();
        });

        return to_route('help.revisions.index');
    }
}
