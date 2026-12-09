<?php

namespace App\Models\Concerns;

use LogicException;

/** Financial history is append-only. Correct mistakes with a new adjustment. */
trait Immutable
{
    protected static function bootImmutable(): void
    {
        static::updating(fn () => throw new LogicException('Financial records cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Financial records cannot be deleted.'));
    }
}
