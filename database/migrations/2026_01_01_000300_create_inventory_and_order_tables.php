<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // migrate:fresh drops tables but not standalone sequences, so reset them explicitly.
        foreach (['order_reference_seq', 'invoice_number_seq', 'credit_note_number_seq'] as $sequence) {
            DB::statement("DROP SEQUENCE IF EXISTS {$sequence}");
            DB::statement("CREATE SEQUENCE {$sequence} START 1001");
        }

        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('batch_number', 80);
            $table->date('expiry_date');
            $table->integer('quantity_on_hand')->default(0);
            $table->integer('quantity_reserved')->default(0);
            $table->string('location', 80)->nullable();
            $table->timestamp('quarantined_at')->nullable();
            $table->string('quarantine_reason')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'batch_number']);
            $table->index(['product_id', 'expiry_date']);
        });
        DB::statement('ALTER TABLE inventory_batches ADD CONSTRAINT inventory_batches_qty_check CHECK (quantity_on_hand >= 0 AND quantity_reserved >= 0 AND quantity_reserved <= quantity_on_hand)');

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->bigInteger('seen_price_minor');        // price shown when the line was last reviewed
            $table->timestamps();
            $table->unique(['cart_id', 'product_id']);
        });
        DB::statement('ALTER TABLE cart_items ADD CONSTRAINT cart_items_qty_check CHECK (quantity > 0)');

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('placed_by')->constrained('users')->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->char('currency', 3);
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('delivery_fee_minor');
            $table->bigInteger('adjustment_minor')->default(0);
            $table->bigInteger('tax_minor');
            $table->bigInteger('total_minor');
            $table->integer('tax_rate_bp');
            $table->string('tax_label', 40)->nullable();
            $table->string('payment_method', 20);
            $table->string('fulfillment_status', 20)->default('placed')->index();
            $table->string('payment_status', 20)->default('awaiting_payment')->index();
            $table->string('return_status', 20)->default('none');
            $table->bigInteger('paid_minor')->default(0);       // verified money received for this order
            $table->bigInteger('refunded_minor')->default(0);
            $table->json('shipping_snapshot');
            $table->json('bank_snapshot')->nullable();
            $table->text('customer_note')->nullable();
            $table->timestamp('reservation_expires_at')->nullable()->index();
            $table->boolean('needs_attention')->default(false)->index();
            $table->string('attention_reason')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['pharmacy_id', 'idempotency_key']);
            $table->index(['pharmacy_id', 'created_at']);
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_method_check CHECK (payment_method IN ('bank_transfer','cod'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_check CHECK (fulfillment_status IN ('placed','confirmed','preparing','dispatched','delivered','cancelled'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_check CHECK (payment_status IN ('awaiting_payment','under_review','partially_paid','paid','refunded','partially_refunded'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_return_check CHECK (return_status IN ('none','partial','full'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_totals_check CHECK (subtotal_minor >= 0 AND delivery_fee_minor >= 0 AND tax_minor >= 0 AND total_minor = subtotal_minor + delivery_fee_minor + adjustment_minor + tax_minor AND paid_minor >= 0 AND refunded_minor >= 0)');
        Schema::table('staff_notifications', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name');
            $table->text('barcode');
            $table->string('unit', 40);
            $table->string('manufacturer_name')->nullable();
            $table->bigInteger('unit_price_minor');
            $table->integer('quantity');
            $table->bigInteger('line_total_minor');
            $table->integer('returned_quantity')->default(0);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_check CHECK (quantity > 0 AND unit_price_minor >= 0 AND line_total_minor = unit_price_minor * quantity AND returned_quantity >= 0 AND returned_quantity <= quantity)');

        Schema::create('order_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_batch_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->integer('returned_quantity')->default(0);
            $table->string('status', 20)->default('reserved'); // reserved | dispatched | released
            $table->timestamps();
            $table->index(['inventory_batch_id', 'status']);
        });
        DB::statement("ALTER TABLE order_allocations ADD CONSTRAINT order_allocations_check CHECK (quantity > 0 AND returned_quantity >= 0 AND returned_quantity <= quantity AND status IN ('reserved','dispatched','released'))");

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index();
            $table->integer('on_hand_delta')->default(0);
            $table->integer('reserved_delta')->default(0);
            $table->integer('on_hand_after');
            $table->integer('reserved_after');
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('import_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
        DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_type_check CHECK (type IN ('receipt','adjustment','reservation','release','dispatch','quarantine','unquarantine','return'))");

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('type', 60);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('customer_visible')->default(true);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->bigInteger('credit_minor')->default(0);
            $table->timestamps();
        });
        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_allocation_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->string('disposition', 20);             // restock | quarantine | discard
            $table->timestamps();
        });
        DB::statement("ALTER TABLE order_return_items ADD CONSTRAINT order_return_items_check CHECK (quantity > 0 AND disposition IN ('restock','quarantine','discard'))");
    }

    public function down(): void
    {
        Schema::table('staff_notifications', fn (Blueprint $table) => $table->dropForeign(['order_id']));
        foreach (['order_return_items', 'order_returns', 'order_events', 'inventory_movements', 'order_allocations', 'order_items', 'orders', 'cart_items', 'carts', 'inventory_batches'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::statement('DROP SEQUENCE IF EXISTS order_reference_seq');
        DB::statement('DROP SEQUENCE IF EXISTS invoice_number_seq');
        DB::statement('DROP SEQUENCE IF EXISTS credit_note_number_seq');
    }
};
