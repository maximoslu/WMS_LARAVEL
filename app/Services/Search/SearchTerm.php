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
    public static function rank(Builder $query, string $term, array $columns, ?string $codeRelation = null): Builder
    {
        $prefix = self::escapeLike($term).'%';
        $exactSql = implode(' OR ', array_map(fn (string $column): string => "$column = ?", $columns));
        $likeSql = implode(' OR ', array_map(fn (string $column): string => "$column LIKE ? ESCAPE '!'", $columns));
        $exact = array_fill(0, count($columns), $term);
        $startsWith = array_fill(0, count($columns), $prefix);
        $matches = array_fill(0, count($columns), mb_strlen($term) >= 3 ? '%'.$prefix : $prefix);

        $pattern = $matches[0];

        return $query
            ->where(function (Builder $matchesQuery) use ($exactSql, $likeSql, $exact, $matches, $codeRelation, $pattern): void {
                $matchesQuery->whereRaw("($exactSql OR $likeSql)", [...$exact, ...$matches]);
                if ($codeRelation !== null) {
                    $matchesQuery->orWhereHas($codeRelation, fn (Builder $codes) => $codes
                        ->whereColumn('item_codes.client_id', 'items.client_id')
                        ->whereRaw("item_codes.value LIKE ? ESCAPE '!'", [$pattern]));
                }
            })
            ->selectRaw("CASE WHEN ($exactSql) THEN 0 WHEN ($likeSql) THEN 1 ELSE 2 END AS match_rank", [...$exact, ...$startsWith])
            ->orderBy('match_rank');
    }

    public static function escapeLike(string $term): string
    {
        return strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }
}
