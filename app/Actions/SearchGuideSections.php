<?php

namespace App\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class SearchGuideSections
{
    public static function query(Request $request): string
    {
        $query = $request->query('q') ?? '';
        abort_unless(is_string($query) && mb_strlen($query) <= 160, 422);

        return trim($query);
    }

    /**
     * @param  Collection<int,array{anchor:string,heading:string,body:string}>  $sections
     * @return list<array{anchor:string,heading:string,excerpt:string}>
     */
    public static function search(string $title, Collection $sections, string $query): array
    {
        $results = [];
        if ($query !== '' && $sections->isNotEmpty()) {
            $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (in_array($terms[0] ?? '', ['how', 'what', 'where', 'when', 'which'], true)) {
                $terms = array_values(array_diff($terms, ['how', 'what', 'where', 'when', 'which', 'do', 'does', 'is', 'are', 'i', 'the', 'a', 'an', 'to', 'in', 'belong']));
            }
            foreach ($sections as $section) {
                if (self::matches($section['heading'].' '.$section['body'], $terms)) {
                    $results[] = self::result($section, $terms);
                }
            }
            if ($results === [] && self::matches($title, $terms)) {
                $results[] = self::result($sections->firstOrFail(), $terms);
            }
        }

        return $results;
    }

    /** @param list<string> $terms */
    private static function matches(string $text, array $terms): bool
    {
        return $terms !== [] && Str::containsAll(mb_strtolower($text), $terms);
    }

    /**
     * @param  array{anchor:string,heading:string,body:string}  $section
     * @param  list<string>  $terms
     * @return array{anchor:string,heading:string,excerpt:string}
     */
    private static function result(array $section, array $terms): array
    {
        $body = $section['body'];
        foreach ($terms as $term) {
            $position = mb_stripos($body, $term);
            if ($position !== false) {
                if ($position > 45) {
                    $body = '…'.mb_substr($body, $position - 45);
                }
                break;
            }
        }

        return ['anchor' => $section['anchor'], 'heading' => $section['heading'], 'excerpt' => Str::limit($body, 160, '…')];
    }
}
