<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the audit trail: who did what and when. Written by AuditLogger throughout the flow.
 */
class AuditLog extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * details holds extra information; it is saved as JSON and read back as a PHP array.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /**
     * The user who performed the action.
     *
     * @return BelongsTo<User>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
