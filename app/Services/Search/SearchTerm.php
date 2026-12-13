<?php

namespace App\Services\Search;

use Illuminate\Database\Eloquent\Builder;

final class SearchTerm
{
    public const LIMIT = 5;

    /**
     * Only pass columns or SQL expressions defined by the provider.
     * The search term is always passed as a binding.
     *
     * @param  list<string>  $columns
     */
    public static function rank(Builder $query, string $term, array $columns): Builder
    {
        $prefix = self::escapeLike($term).'%';
        $exactSql = implode(' OR ', array_map(fn (string $column): string => "$column = ?", $columns));
        $likeSql = implode(' OR ', array_map(fn (string $column): string => "$column LIKE ? ESCAPE '!'", $columns));
        $exact = array_fill(0, count($columns), $term);
        $startsWith = array_fill(0, count($columns), $prefix);
        $matches = array_fill(0, count($columns), mb_strlen($term) >= 3 ? '%'.$prefix : $prefix);

        return $query
            ->whereRaw("($exactSql OR $likeSql)", [...$exact, ...$matches])
            ->selectRaw("CASE WHEN ($exactSql) THEN 0 WHEN ($likeSql) THEN 1 ELSE 2 END AS match_rank", [...$exact, ...$startsWith])
            ->orderBy('match_rank');
    }

    public static function escapeLike(string $term): string
    {
        return strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }
}
