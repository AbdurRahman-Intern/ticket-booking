<?php

namespace App\Support;

use Closure;

/**
 * Describes tables, forms and buttons for the generic React pages
 * (pages/shared/list.tsx and detail.tsx). Defining a new screen then needs only PHP.
 */
final class Ui
{
    /** @return array<string, string> type: text|money|status|date|bool|image */
    public static function column(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }

    /**
     * type: text|email|password|number|date|textarea|select|checkbox|checkboxes|file
     *
     * @param  array<string, mixed>  $extra  required, default, options, help, span
     * @return array<string, mixed>
     */
    public static function field(string $name, string $label, string $type = 'text', array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'type' => $type, ...$extra];
    }

    /** @param array<int|string, string> $options value => label @return list<array{value: string, label: string}> */
    public static function options(array $options): array
    {
        return array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => $label], array_keys($options), $options);
    }

    /** Options where the label is derived from the value ("round_trip" -> "Round trip"). */
    public static function choices(string ...$values): array
    {
        return array_map(fn ($v) => ['value' => $v, 'label' => ucfirst(str_replace('_', ' ', $v))], $values);
    }

    /**
     * A button. With `fields` it opens a form dialog; with `confirm` it asks first.
     * method "get" is a normal link.
     *
     * @return array<string, mixed>
     */
    public static function action(string $label, string $url, string $method = 'post', string $variant = 'outline', ?string $confirm = null, array $fields = []): array
    {
        return compact('label', 'url', 'method', 'variant', 'confirm', 'fields');
    }

    public static function link(string $label, string $url, string $variant = 'outline'): array
    {
        return self::action($label, $url, 'get', $variant);
    }

    /** @return array{amount: int, currency: string} */
    public static function money(int $amount, string $currency): array
    {
        return compact('amount', 'currency');
    }

    /** Server-side pagination: only one page of rows is ever sent to the browser. */
    public static function paginate($query, Closure $row, int $perPage = 15): array
    {
        $page = $query->paginate($perPage)->withQueryString();

        return [
            'data' => $page->getCollection()->map($row)->values()->all(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ];
    }

    /** Case-insensitive "contains" search that works on PostgreSQL, MySQL and SQLite. */
    public static function search($query, ?string $term, array $columns): void
    {
        if ($term === null || trim($term) === '') {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['', '', ''], mb_strtolower(trim($term))).'%';

        $query->where(function ($q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
            }
        });
    }
}
