<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A notification received from a supplier (webhook), stored for processing and debugging.
 */
class WebhookEvent extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * payload is saved as JSON and read back as an array.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
