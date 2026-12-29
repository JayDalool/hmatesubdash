<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Shared steps of the list pages whose rows are filtered and sorted in PHP (statuses are
 * calculated, not stored): the view, the sort, and one page of rows. The lists hold tens to
 * low hundreds of rows, so working on the whole set in memory is fine.
 */
class ListPage
{
    public const PER_PAGE = 25;

    // The view asked for, if it is one of the page's views; otherwise the first (All).
    public static function view(Request $request, array $views): string
    {
        $view = $request->query('view');

        return is_string($view) && array_key_exists($view, $views) ? $view : array_key_first($views);
    }

    /**
     * The sort asked for, as [column, direction]. $columns maps each column the user may sort by
     * to the direction its first click sorts in; anything else falls back to $default, so a
     * column hidden from the user cannot be used to order the rows either.
     */
    public static function sort(Request $request, array $columns, string $default): array
    {
        $sort = $request->query('sort');
        $sort = is_string($sort) && array_key_exists($sort, $columns) ? $sort : $default;
        $dir = $request->query('dir');

        return [$sort, in_array($dir, ['asc', 'desc'], true) ? $dir : $columns[$sort]];
    }

    /**
     * Rows ordered by $key in $dir. Rows without a value (null) go last in both directions; ties
     * keep the order of $then (ascending).
     */
    public static function sortRows(Collection $rows, callable $key, string $dir, callable $then): Collection
    {
        return $rows->sort(function ($a, $b) use ($key, $dir, $then) {
            [$x, $y] = [$key($a), $key($b)];

            if ($x === null || $y === null) {
                if ($x !== $y) {
                    return $x === null ? 1 : -1;
                }
            } elseif ($order = $x <=> $y) {
                return $dir === 'desc' ? -$order : $order;
            }

            return $then($a) <=> $then($b);
        })->values();
    }

    // This page's address with some query parameters changed; null removes one. The page number
    // is always dropped: a new view, filter or sort starts on the first page.
    public static function url(array $changes): string
    {
        $query = Arr::query(array_merge(Arr::except(request()->query(), 'page'), $changes));

        return request()->url() . ($query !== '' ? '?' . $query : '');
    }

    // One page of the rows; the links keep the rest of the query string. A page past the end
    // shows the last page rather than an empty list.
    public static function paginate(Collection $rows, Request $request, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $last = max(1, (int) ceil($rows->count() / $perPage));
        $page = min($last, max(1, (int) filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['default' => 1]])));

        return (new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, [
            'path' => $request->url(),
        ]))->withQueryString();
    }

    // The same for the lists filtered and sorted in SQL: one page of the query's rows, and a page
    // past the end shows the last page. Only then is the query run again, for that page's rows
    // (the count is known).
    public static function paginateQuery(Builder $query, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $rows = $query->paginate($perPage)->withQueryString();

        return $rows->currentPage() > $rows->lastPage()
            ? $query->paginate($perPage, ['*'], 'page', $rows->lastPage(), $rows->total())->withQueryString()
            : $rows;
    }
}
