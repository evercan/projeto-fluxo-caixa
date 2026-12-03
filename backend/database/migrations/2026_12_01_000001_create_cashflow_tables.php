<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('account_id');
            $table->string('type', 10);
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('BRL');
            $table->date('business_date');
            $table->string('description', 240);
            $table->timestampsTz();
            $table->index(['account_id', 'business_date', 'created_at']);
        });

        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_type_check CHECK (type IN ('credit', 'debit'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_currency_check CHECK (currency = 'BRL')");

        Schema::create('idempotency_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('account_id');
            $table->string('idempotency_key', 128);
            $table->char('payload_hash', 64);
            $table->foreignUuid('entry_id')->constrained('ledger_entries')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['account_id', 'idempotency_key']);
            $table->unique('entry_id');
        });

        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event_type', 100);
            $table->uuid('aggregate_id');
            $table->uuid('account_id');
            $table->date('business_date');
            $table->jsonb('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('available_at')->useCurrent();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('dead_lettered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['processed_at', 'dead_lettered_at', 'available_at', 'created_at'], 'outbox_pending_idx');
            $table->index(['account_id', 'business_date', 'processed_at'], 'outbox_balance_status_idx');
        });

        Schema::create('daily_balances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('account_id');
            $table->date('business_date');
            $table->char('currency', 3)->default('BRL');
            $table->decimal('credits', 18, 2)->default(0);
            $table->decimal('debits', 18, 2)->default(0);
            $table->decimal('net_balance', 18, 2)->default(0);
            $table->timestampTz('updated_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['account_id', 'business_date', 'currency'], 'daily_balance_scope_unique');
            $table->index(['account_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_balances');
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('idempotency_records');
        Schema::dropIfExists('ledger_entries');
    }
};
