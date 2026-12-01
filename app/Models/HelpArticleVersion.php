<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** @property list<array{access:string,heading:string,body:string}> $sections */
class HelpArticleVersion extends Model
{
    public const STAFF_GUIDE = 'feedback-follow-up';

    public const CUSTOMER_GUIDE = 'delivery-feedback-and-tasks';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['sections' => 'array', 'published_at' => 'immutable_datetime'];
    }

    /** @return Builder<self> */
    public static function published(string $slug, string $audience): Builder
    {
        return self::where('scope', 'global')->where('slug', $slug)->where('audience', $audience)->whereNotNull('published_at')->orderByDesc('version');
    }
}
