<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portable schema (SQLite for dev/test, PostgreSQL for staging). Money is always
 * integer minor units (bigInteger). Every business-owned table carries business_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type')->default('retail');
            $t->string('currency', 3)->default('KES');
            $t->unsignedTinyInteger('fy_start_month')->default(1);
            $t->string('timezone')->default('Africa/Nairobi');
            $t->boolean('is_demo')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('business_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role'); // owner|accountant|bookkeeper|viewer
            $t->timestamps();
            $t->unique(['business_id', 'user_id']);
        });

        Schema::create('invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('email');
            $t->string('role');
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invited_by')->constrained('users');
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('kind'); // bank|mobile_money|cash
            $t->string('currency', 3)->default('KES');
            $t->bigInteger('opening_minor')->default(0);
            $t->date('opening_date')->nullable();
            $t->string('mask')->nullable();
            $t->timestamps();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('kind'); // income|expense|transfer|other
            $t->boolean('is_system')->default(false);
            $t->timestamps();
            $t->unique(['business_id', 'name']);
        });

        Schema::create('period_locks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7); // YYYY-MM
            $t->string('status')->default('closed'); // closed|reopened
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('reopened_by')->nullable()->constrained('users');
            $t->timestamp('reopened_at')->nullable();
            $t->text('reopen_reason')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'month']);
        });

        Schema::create('import_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('format_key'); // preset key or 'custom'
            $t->json('mapping');
            $t->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->foreignId('profile_id')->nullable()->constrained('import_profiles');
            $t->string('filename');
            $t->string('file_hash', 64);
            $t->string('format_key');
            $t->string('origin')->default('user-submitted');
            $t->unsignedInteger('rows_total')->default(0);
            $t->unsignedInteger('rows_new')->default(0);
            $t->unsignedInteger('rows_duplicate')->default(0);
            $t->unsignedInteger('rows_failed')->default(0);
            $t->json('problems')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['business_id', 'file_hash']);
        });

        Schema::create('categorisation_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('pattern');
            $t->foreignId('category_id')->constrained('categories');
            $t->string('source')->default('manual'); // manual|learned
            $t->integer('priority')->default(100);
            $t->unsignedInteger('hits')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->foreignId('import_batch_id')->nullable()->constrained();
            $t->date('posted_on');
            $t->string('posted_time', 8)->nullable();
            $t->string('description');
            $t->string('reference')->nullable();
            $t->string('counterparty')->nullable();
            $t->bigInteger('amount_minor'); // signed: + money in, - money out
            $t->string('currency', 3)->default('KES');
            $t->string('kind')->default('import'); // import|cash|adjustment|reversal
            $t->foreignId('reverses_id')->nullable()->constrained('transactions');
            $t->foreignId('replaces_id')->nullable()->constrained('transactions');
            $t->foreignId('category_id')->nullable()->constrained('categories');
            $t->string('category_source')->nullable(); // import|rule|user
            $t->string('recon_state')->default('unmatched'); // unmatched|needs_review|matched
            $t->string('transfer_group')->nullable();
            $t->string('fingerprint', 40);
            $t->string('origin')->default('user-submitted');
            $t->json('raw')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['business_id', 'posted_on']);
            $t->index(['business_id', 'fingerprint']);
            $t->index(['business_id', 'account_id']);
            $t->index(['business_id', 'recon_state']);
            $t->index('reverses_id');
            $t->index('replaces_id');
            $t->index('transfer_group');
            $t->index('import_batch_id');
            $t->index('category_id');
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained();
            $t->string('number');
            $t->date('issue_date');
            $t->date('due_date');
            $t->string('status')->default('draft'); // draft|sent|part_paid|paid|void
            $t->bigInteger('total_minor');
            $t->string('currency', 3)->default('KES');
            $t->text('notes')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['business_id', 'number']);
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity')->default(1);
            $t->bigInteger('unit_minor');
            $t->timestamps();
        });

        // Append-only: allocation of a payment to an invoice. Undo = a negative row.
        Schema::create('payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('transaction_id')->constrained();
            $t->foreignId('invoice_id')->constrained();
            $t->bigInteger('amount_minor'); // signed
            $t->foreignId('reverses_id')->nullable()->constrained('payment_allocations');
            $t->text('reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index('transaction_id');
            $t->index('invoice_id');
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('vendor');
            $t->date('expense_date');
            $t->bigInteger('amount_minor'); // positive
            $t->string('currency', 3)->default('KES');
            $t->foreignId('category_id')->nullable()->constrained('categories');
            $t->text('notes')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->string('original_name');
            $t->string('mime');
            $t->unsignedInteger('size');
            $t->string('sha256', 64);
            $t->foreignId('uploaded_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('reconciliation_matches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('transaction_id')->constrained();
            $t->string('target_type'); // invoice|expense|transaction
            $t->unsignedBigInteger('target_id');
            $t->unsignedTinyInteger('score');
            $t->json('breakdown');
            $t->string('state')->default('proposed'); // proposed|pending_approval|confirmed|rejected|undone
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'transaction_id']);
            $t->index(['target_type', 'target_id']);
        });

        Schema::create('approval_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('type'); // match|period_reopen
            $t->json('payload');
            $t->string('status')->default('pending'); // pending|approved|declined
            $t->text('reason')->nullable();
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->text('decision_note')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->text('reason')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['business_id', 'created_at']);
            $t->index(['entity_type', 'entity_id']);
        });

        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('token_hash', 64)->unique();
            $t->string('ability')->default('read'); // read|write
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['api_tokens', 'audit_logs', 'approval_requests', 'reconciliation_matches', 'receipts', 'expenses', 'payment_allocations', 'invoice_items', 'invoices', 'customers', 'transactions', 'categorisation_rules', 'import_batches', 'import_profiles', 'period_locks', 'categories', 'accounts', 'invitations', 'business_user', 'businesses'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
