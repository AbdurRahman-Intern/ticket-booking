<?php

namespace App\Support;

use Closure;

/**
 * Describes tables, forms and buttons for the generic React pages
 * (pages/shared/list.tsx and detail.tsx). Defining a new screen then needs only PHP.
 */
final class Ui
{
    /**
     * Describe one table column for the React list page.
     *
     * @param  string  $key  name of the field in each row
     * @param  string  $label  heading shown to the user
     * @param  string  $type  text|money|status|date|bool|image (decides how the value is drawn)
     * @return array<string, string> the column description
     */
    public static function column(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }

    /**
     * Describe one form field for the React form.
     *
     * type: text|email|password|number|date|textarea|select|checkbox|checkboxes|file
     *
     * @param  string  $name  input name sent to the server
     * @param  string  $label  text shown next to the field
     * @param  string  $type  kind of input (see the list above)

     * @param  array<string, mixed>  $extra  required, default, options, help, span
     * @return array<string, mixed>
     */
    public static function field(string $name, string $label, string $type = 'text', array $extra = []): array
    {
        // The "..." spreads $extra into the array, so extras can add or override keys.
        return ['name' => $name, 'label' => $label, 'type' => $type, ...$extra];
    }

    /**
     * Turn a value => label map into the list the React select box expects.
     *
     * @param  array<int|string, string>  $options  value => label
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $options): array
    {
        // Walk the keys and labels together; values are cast to string for the browser.
        return array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => $label], array_keys($options), $options);
    }

    /**
     * Options where the label is derived from the value ("round_trip" -> "Round trip").
     *
     * @param  string  ...$values  the option values
     * @return list<array{value: string, label: string}>
     */
    public static function choices(string ...$values): array
    {
        // Replace underscores by spaces and capitalise the first letter to make a readable label.
        return array_map(fn ($v) => ['value' => $v, 'label' => ucfirst(str_replace('_', ' ', $v))], $values);
    }

    /**
     * A button. With `fields` it opens a form dialog; with `confirm` it asks first.
     * method "get" is a normal link.
     *
     * @param  string  $label  button text
     * @param  string  $url  where the button sends the request
     * @param  string  $method  HTTP method (get, post, put, delete)
     * @param  string  $variant  visual style of the button
     * @param  string|null  $confirm  question to ask before sending, or null for none
     * @param  array  $fields  form fields to show in a dialog first (see field())
     * @return array<string, mixed>
     */
    public static function action(string $label, string $url, string $method = 'post', string $variant = 'outline', ?string $confirm = null, array $fields = []): array
    {
        // compact() builds an array from the variables with these names.
        return compact('label', 'url', 'method', 'variant', 'confirm', 'fields');
    }

    /**
     * A button that is just a normal link (GET request).
     *
     * @param  string  $label  button text
     * @param  string  $url  where it goes
     * @param  string  $variant  visual style of the button
     * @return array<string, mixed> the action description
     */
    public static function link(string $label, string $url, string $variant = 'outline'): array
    {
        return self::action($label, $url, 'get', $variant);
    }

    /**
     * Package a money value for the browser: the amount stays an integer in minor units and the
     * React page formats it. Sorting by 'amount' therefore works correctly.
     *
     * @param  int  $amount  minor units
     * @param  string  $currency  currency code
     * @return array{amount: int, currency: string}
     */
    public static function money(int $amount, string $currency): array
    {
        return compact('amount', 'currency');
    }

    /**
     * Server-side pagination: only one page of rows is ever sent to the browser.
     *
     * @param  mixed  $query  an Eloquent query builder
     * @param  Closure  $row  turns one model into the array shown in the table
     * @param  int  $perPage  rows per page
     * @return array the rows plus paging information
     */
    public static function paginate($query, Closure $row, int $perPage = 15): array
    {
        // Ask the database for just one page; withQueryString keeps filters in the page links.
        $page = $query->paginate($perPage)->withQueryString();

        // Convert each model with $row; values() resets the numbering so JSON is a list.
        return [
            'data' => $page->getCollection()->map($row)->values()->all(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ];
    }

    /**
     * Case-insensitive "contains" search that works on PostgreSQL, MySQL and SQLite.
     *
     * Changes the given query in place. $columns must be trusted column names written in code
     * (never user input), because they are inserted into the SQL text.
     *
     * @param  mixed  $query  an Eloquent query builder
     * @param  string|null  $term  what the user typed
     * @param  array  $columns  column names to search in
     */
    public static function search($query, ?string $term, array $columns): void
    {
        // Nothing typed: do not filter at all.
        if ($term === null || trim($term) === '') {
            return;
        }

        // Build the LIKE pattern. Backslash, % and _ are removed so users cannot inject wildcards.
        $like = '%'.str_replace(['\\', '%', '_'], ['', '', ''], mb_strtolower(trim($term))).'%';

        // Group the OR conditions in brackets so they do not mix with other filters on the query.
        $query->where(function ($q) use ($columns, $like) {
            foreach ($columns as $column) {
                // The search term goes in as a bound parameter (?), which protects against SQL injection.
                $q->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
            }
        });
    }
}
