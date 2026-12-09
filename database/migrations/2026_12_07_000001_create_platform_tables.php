<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Agencies (tenants), reference data, suppliers and website content. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();          // e.g. AET-7QK4MD
            $table->string('name');
            $table->string('logo_path')->nullable();
            $table->string('contact_name');
            $table->string('email');
            $table->string('phone', 40);
            $table->string('country', 80);
            $table->string('city', 80);
            $table->string('address')->nullable();
            $table->string('license_number', 80)->nullable();
            $table->string('website')->nullable();
            $table->string('status', 20)->default('active')->index(); // active | suspended
            $table->boolean('show_publicly')->default(false);
            $table->timestamps();
        });

        // agency_id = NULL means platform staff (Super Admin).
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('agency_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('airlines', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('iata_code', 3)->unique();
            $table->string('icao_code', 4)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('contact')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('airports', function (Blueprint $table) {
            $table->id();
            $table->string('iata_code', 3)->unique();
            $table->string('name');
            $table->string('city', 80)->index();
            $table->string('country', 80);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('driver', 40);                   // key in ProviderRegistry::DRIVERS
            $table->string('base_url')->nullable();
            $table->string('auth_method', 40)->nullable();
            $table->text('credentials')->nullable();        // encrypted JSON
            $table->string('environment', 20)->default('sandbox');
            $table->boolean('is_active')->default(false);
            $table->string('connection_status', 20)->default('untested');
            $table->timestamp('last_success_at')->nullable();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->unsignedBigInteger('error_count')->default(0);
            $table->unsignedBigInteger('total_response_ms')->default(0);
            $table->timestamps();
        });

        Schema::create('api_logs', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_code', 40)->index();
            $table->string('operation', 40);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->boolean('successful');
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_code', 40);
            $table->string('event_id', 120);
            $table->json('payload');
            $table->timestamps();
            $table->unique(['supplier_code', 'event_id']); // each event is accepted once
        });

        Schema::create('fee_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 20)->default('booking');  // booking | cancellation | modification
            $table->string('scope', 20)->default('global');  // global | agency | airline | supplier
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('airline_code', 3)->nullable();
            $table->string('supplier_code', 40)->nullable();
            $table->string('type', 20);                      // fixed | percentage
            $table->unsignedBigInteger('value');             // minor units, or basis points
            $table->string('currency', 3)->default('USD');
            $table->boolean('per_passenger')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Partner applications and contact messages share one table.
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('partner')->index();
            $table->string('agency_name')->nullable();
            $table->string('contact_name');
            $table->string('email');
            $table->string('phone', 40);
            $table->string('city', 80)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('new');
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value')->nullable();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80)->index();
            $table->string('subject')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        // Laravel's standard database notification table.
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'audit_logs', 'settings', 'announcements', 'inquiries', 'fee_rules', 'webhook_events', 'api_logs', 'suppliers', 'airports', 'airlines'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agency_id');
            $table->dropColumn('is_active');
        });
        Schema::dropIfExists('agencies');
    }
};
