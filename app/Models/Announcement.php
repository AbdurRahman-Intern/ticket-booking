<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message from the platform owner shown to users while it is active.
 */
class Announcement extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * is_active is stored as 0/1 and used as true/false.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
