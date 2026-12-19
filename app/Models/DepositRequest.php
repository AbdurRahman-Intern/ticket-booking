<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agency's report that it paid money (bank transfer, cash...) with a receipt.
 *
 * It starts as "pending" and does NOT change the wallet. Only when an admin approves it
 * (DepositService) is the wallet credited.
 */
class DepositRequest extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    // Default status for a new request (set in PHP before it is saved).
    protected $attributes = ['status' => 'pending'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * payment_date becomes a date, reviewed_at a date-time.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['payment_date' => 'date', 'reviewed_at' => 'datetime'];
    }

    /**
     * The agency user who registered the payment.
     *
     * @return BelongsTo<User>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The platform admin who approved or rejected it.
     *
     * @return BelongsTo<User>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
