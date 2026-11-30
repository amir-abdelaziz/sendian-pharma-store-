<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money received from a pharmacy (verified bank transfer or collected cash).
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('method', 20);                  // bank_transfer | cash
            $table->char('currency', 3);
            $table->bigInteger('amount_minor');
            $table->string('reference', 120);              // bank reference / collection reference
            $table->date('received_on');
            $table->uuid('idempotency_key')->unique();
            $table->string('status', 20)->default('posted'); // posted | reversed
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();
            $table->index(['pharmacy_id', 'received_on']);
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_check CHECK (amount_minor > 0 AND method IN ('bank_transfer','cash') AND status IN ('posted','reversed'))");
        // The same bank reference can only be posted once.
        DB::statement("CREATE UNIQUE INDEX payments_unique_reference ON payments (method, lower(reference)) WHERE status = 'posted'");

        Schema::create('transfer_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->string('reference', 120);
            $table->bigInteger('claimed_amount_minor')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->string('receipt_mime', 100)->nullable();
            $table->string('status', 20)->default('submitted')->index(); // submitted | accepted | rejected
            $table->text('review_message')->nullable();    // customer-visible
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE transfer_submissions ADD CONSTRAINT transfer_submissions_status_check CHECK (status IN ('submitted','accepted','rejected'))");

        Schema::create('cod_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('collected_by_name');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('delivery_fee_minor');
            $table->bigInteger('adjustment_minor')->default(0);
            $table->bigInteger('tax_minor');
            $table->bigInteger('total_minor');
            $table->integer('tax_rate_bp');
            $table->json('seller_snapshot');
            $table->json('buyer_snapshot');
            $table->json('lines');
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pharmacy_id', 'issued_on']);
        });
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_total_check CHECK (total_minor = subtotal_minor + delivery_fee_minor + adjustment_minor + tax_minor AND total_minor >= 0)');

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_return_id')->nullable()->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('amount_minor');
            $table->text('reason');
            $table->date('issued_on');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE credit_notes ADD CONSTRAINT credit_notes_amount_check CHECK (amount_minor > 0)');

        // Explicit application of a payment or a credit note to an invoice.
        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('credit_note_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE allocations ADD CONSTRAINT allocations_check CHECK (amount_minor > 0 AND ((payment_id IS NOT NULL)::int + (credit_note_id IS NOT NULL)::int = 1))');

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('credit_note_id')->nullable()->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('amount_minor');
            $table->string('method', 20);                  // bank_transfer | cash
            $table->string('reference', 120);
            $table->date('refunded_on');
            $table->uuid('idempotency_key')->unique();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_check CHECK (amount_minor > 0 AND method IN ('bank_transfer','cash') AND ((payment_id IS NOT NULL)::int + (credit_note_id IS NOT NULL)::int = 1))");

        Schema::create('finance_items', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);                    // advance_on_cancelled_order | late_transfer | protected_reservation
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('transfer_submission_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('amount_minor')->nullable();
            $table->string('status', 20)->default('open')->index(); // open | resolved
            $table->string('resolution', 40)->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX finance_items_one_open ON finance_items (type, order_id, COALESCE(payment_id, 0), COALESCE(transfer_submission_id, 0)) WHERE status = 'open'");
    }

    public function down(): void
    {
        foreach (['finance_items', 'refunds', 'allocations', 'credit_notes', 'invoices', 'cod_collections', 'transfer_submissions', 'payments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
