<?php

namespace App\Models\Concerns;

use LogicException;

/** Financial history is append-only. Correct mistakes with a new adjustment. */
trait Immutable
{
    /**
     * Registered automatically by Laravel when the model boots. Blocks edits and deletes of the
     * record by throwing, so ledger history can never be rewritten (mistakes are fixed by a new
     * adjustment transaction).
     *
     * @return void
     */
    protected static function bootImmutable(): void
    {
        static::updating(fn () => throw new LogicException('Financial records cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Financial records cannot be deleted.'));
    }
}
