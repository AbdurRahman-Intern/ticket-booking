<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Wallets, double-entry ledger, deposits, bookings, tickets and refunds. */
return new class extends Migration
{
    public function up(): void
    {
        // A fast summary of the ledger. The ledger remains the source of truth.
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->restrictOnDelete();
            $table->string('currency', 3);
            $table->bigInteger('available_minor')->default(0);
            $table->bigInteger('reserved_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80);                  // e.g. agency:5:available
            $table->string('type', 20);                  // asset | liability | revenue | equity
            $table->string('currency', 3);
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['code', 'currency']);
        });

        Schema::create('passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $this->personColumns($table);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'last_name']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 80);
            $table->string('supplier_code', 40);
            $table->string('airline_code', 3)->index();
            $table->string('airline_name');
            $table->string('status', 20)->index();
            $table->string('pnr', 20)->nullable()->index();
            $table->string('supplier_reference', 80)->nullable();
            $table->string('origin', 3);
            $table->string('destination', 3);
            $table->dateTime('departure_at')->index();
            // The offer exactly as sold (itinerary, baggage, fare conditions).
            $table->json('offer');
            // Price breakdown frozen at the time of booking.
            $table->string('currency', 3);
            $table->bigInteger('fare_minor');
            $table->bigInteger('taxes_minor');
            $table->bigInteger('supplier_fees_minor');
            $table->bigInteger('service_fee_minor');
            $table->bigInteger('total_minor');
            $table->json('fee_rule')->nullable();
            $table->string('contact_email');
            $table->string('contact_phone', 40);
            $table->string('failure_reason')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('ticketed_at')->nullable()->index();
            $table->timestamps();
            // The same form submitted twice can never create two bookings.
            $table->unique(['agency_id', 'idempotency_key']);
        });

        Schema::create('booking_passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('passenger_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10);                  // adult | child | infant
            $this->personColumns($table);
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_passenger_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('ticket_number', 40)->unique();
            $table->string('status', 20)->default('issued'); // issued | refunded
            $table->boolean('is_demo')->default(false);
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        Schema::create('deposit_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('method', 40);
            $table->string('bank')->nullable();
            $table->string('transaction_reference', 100);
            $table->date('payment_date');
            $table->string('receipt_path');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'transaction_reference']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('requested')->index(); // requested | processing | approved | rejected
            $table->string('reason');
            $table->string('currency', 3);
            $table->bigInteger('supplier_refund_minor')->default(0);
            $table->bigInteger('cancellation_fee_minor')->default(0);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();
        });

        // Every money movement. Rows are never updated or deleted.
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->string('idempotency_key', 100)->unique(); // blocks double posting
            // NULL for platform-only movements such as paying a supplier.
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 30)->index();
            $table->string('currency', 3);
            $table->bigInteger('amount_minor');
            $table->bigInteger('available_before');
            $table->bigInteger('available_after');
            $table->bigInteger('reserved_before');
            $table->bigInteger('reserved_after');
            $table->string('description');
            $table->timestamps();
            $table->index(['agency_id', 'created_at']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->string('direction', 6);              // debit | credit
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });

        // Last line of defence against a negative balance (not supported by SQLite ALTER).
        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_not_negative CHECK (available_minor >= 0 AND reserved_minor >= 0)');
        }
    }

    /** Columns shared by the passenger directory and the per-booking snapshot. */
    private function personColumns(Blueprint $table): void
    {
        $table->string('title', 10);
        $table->string('first_name', 60);
        $table->string('middle_name', 60)->nullable();
        $table->string('last_name', 60);
        $table->string('gender', 10)->nullable();
        $table->date('date_of_birth')->nullable();
        $table->string('nationality', 60)->nullable();
        $table->text('passport_number')->nullable();     // encrypted
        $table->string('passport_country', 60)->nullable();
        $table->date('passport_expiry')->nullable();
    }

    public function down(): void
    {
        foreach (['ledger_entries', 'financial_transactions', 'refunds', 'deposit_requests', 'tickets', 'booking_passengers', 'bookings', 'passengers', 'ledger_accounts', 'wallets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
