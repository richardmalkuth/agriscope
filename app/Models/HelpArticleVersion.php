<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** @property list<array{access:string,heading:string,body:string}> $sections */
class HelpArticleVersion extends Model
{
    public const STAFF_GUIDE = 'feedback-follow-up';

    public const PRODUCTION_ENTRY_GUIDE = 'weekly-production-entry';

    public const PRODUCTION_REPORT_GUIDE = 'weekly-farm-report';

    public const CUSTOMER_GUIDE = 'delivery-feedback-and-tasks';

    // Published revisions retain the original section order and anchors.
    public const STAFF_ASSIGN_TASK = 'section-5';

    public const STAFF_SUBMIT_EVIDENCE = 'section-6';

    public const STAFF_VERIFY_FIX = 'section-7';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['sections' => 'array', 'published_at' => 'immutable_datetime'];
    }

    /**
     * @param  array<string,bool>  $access
     * @return Collection<int,array{anchor:string,heading:string,body:string}>
     */
    public function visibleSections(array $access): Collection
    {
        return collect($this->sections)->filter(fn (array $section) => $access[$section['access']] ?? false)
            ->map(fn (array $section, int $index) => ['anchor' => 'section-'.($index + 1), 'heading' => $section['heading'], 'body' => $section['body']])->values();
    }

    /** @return Builder<self> */
    public static function published(string $slug, string $audience): Builder
    {
        return self::where('scope', 'global')->where('slug', $slug)->where('audience', $audience)->whereNotNull('published_at')->orderByDesc('version');
    }
}
