<?php

namespace Arzcode\Finisterre\Support;

use Arzcode\Finisterre\Support\Concerns\ScopedPerRequest;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A search box's text matched the way people type it: every word has to appear in
 * one of the columns (or in a related record, such as a task's comments), in any
 * order, ignoring case. On PostgreSQL with the unaccent extension accents are ignored
 * too, so "cafe" finds "Café".
 *
 * Whether the extension is installed is kept in the cache for a day, since it hardly
 * ever changes and every search would otherwise ask the database first, and read once
 * per request, in a scoped binding that Octane and the queue workers start empty.
 * Running migrations forgets it, so creating the extension takes effect right away.
 */
class TextSearch
{
    use ScopedPerRequest;

    protected const CACHE_KEY = 'finisterre.text-search.unaccent.';

    /** @var array<string, bool> */
    protected array $unaccent = [];

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<literal-string>  $columns  Column names written in the code, never user input
     * @param  array<string, list<literal-string>>  $relations  Columns searched in the related records, by relation
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, string $search, array $columns, array $relations = []): Builder
    {
        $unaccent = static::current()->hasUnaccent($query->getConnection());
        $words = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            // the wildcards typed are matched literally
            $pattern = '%' . addcslashes($word, '%_\\') . '%';

            $query->where(function(Builder $query) use ($columns, $relations, $pattern, $unaccent): void {
                static::orWhereAnyColumn($query, $columns, $pattern, $unaccent);

                foreach ($relations as $relation => $relatedColumns) {
                    // in a group of its own, so that its ORs don't undo the condition tying the record to its parent
                    $query->orWhereHas($relation, fn(Builder $related) => $related->where(
                        fn(Builder $related) => static::orWhereAnyColumn($related, $relatedColumns, $pattern, $unaccent)
                    ));
                }
            });
        }

        return $query;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<literal-string>  $columns
     */
    protected static function orWhereAnyColumn(Builder $query, array $columns, string $pattern, bool $unaccent): void
    {
        foreach ($columns as $column) {
            // PostgreSQL strips the accents from the text the same way it does from the column
            $unaccent
                ? $query->orWhereRaw('unaccent(' . $column . ') ilike unaccent(?)', [$pattern])
                : $query->orWhereLike($column, $pattern);
        }
    }

    /**
     * Forget the answers, for code that creates or drops the extension.
     */
    public static function forget(): void
    {
        static::current()->unaccent = [];

        foreach (array_keys(Typed::array(config('database.connections'))) as $name) {
            rescue(fn() => Cache::forget(self::cacheKey((string)$name)), report: false);
        }
    }

    protected function hasUnaccent(ConnectionInterface $connection): bool
    {
        if (! $connection instanceof Connection || $connection->getDriverName() !== 'pgsql') {
            return false;
        }

        $name = (string)$connection->getName();
        $ask = fn(): bool => (bool)rescue(
            fn() => $connection->scalar("select exists(select 1 from pg_extension where extname = 'unaccent')"),
            false,
            report: false,
        );

        // a cache store that can't be reached (its table not migrated yet) just means asking
        return $this->unaccent[$name] ??= (bool)rescue(
            fn() => Cache::remember(self::cacheKey($name), now()->addDay(), $ask),
            $ask,
            report: false,
        );
    }

    protected static function cacheKey(string $connection): string
    {
        return self::CACHE_KEY . $connection;
    }
}
