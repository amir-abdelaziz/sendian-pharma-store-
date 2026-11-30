<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['manufacturers', 'agents', 'categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('name_normalized')->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_search');                 // normalised for search
            $table->text('barcode')->unique();             // text: leading zeroes preserved
            $table->foreignId('manufacturer_id')->constrained()->restrictOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->bigInteger('original_price_minor');
            $table->bigInteger('sale_price_minor');
            $table->bigInteger('cost_price_minor')->nullable();   // staff-only acquisition cost
            $table->string('unit', 40);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false)->index(); // published
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index('name_search');
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_prices_check CHECK (original_price_minor >= 0 AND sale_price_minor >= 0 AND (cost_price_minor IS NULL OR cost_price_minor >= 0))');
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_barcode_check CHECK (barcode ~ '^[0-9A-Za-z-]{1,64}$')");

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->json('derivatives');
            $table->string('alt_text')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX product_images_one_primary ON product_images (product_id) WHERE is_primary');

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);                    // products | batches
            $table->string('mode', 30);                    // create_only | upsert | opening_stock
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('token', 64)->unique();
            $table->string('file_path');
            $table->string('original_name');
            $table->char('file_sha256', 64);
            $table->string('status', 20)->default('previewed'); // previewed | applied | failed | stale | rejected
            $table->char('state_fingerprint', 64)->nullable();
            $table->json('summary')->nullable();
            $table->json('mappings')->nullable();
            $table->json('rows')->nullable();              // validated, normalised rows
            $table->json('errors')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE imports ADD CONSTRAINT imports_status_check CHECK (status IN ('previewed','applied','failed','stale','rejected'))");
    }

    public function down(): void
    {
        foreach (['imports', 'product_images', 'products', 'categories', 'agents', 'manufacturers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
