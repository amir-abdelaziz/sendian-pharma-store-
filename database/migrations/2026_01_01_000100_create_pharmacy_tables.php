<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 40);
            $table->string('contact_name')->nullable();
            $table->string('address_line');
            $table->string('city');
            $table->string('area')->nullable();
            $table->text('delivery_notes')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('status', 30)->default('pending_review')->index();
            $table->text('status_message')->nullable();   // customer-visible reason for the current state
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE pharmacies ADD CONSTRAINT pharmacies_status_check CHECK (status IN ('pending_review','changes_requested','active','suspended','blocked'))");
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('pharmacy_id')->references('id')->on('pharmacies')->restrictOnDelete();
        });

        Schema::create('pharmacy_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->unsignedInteger('version');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('status', 30)->default('submitted');
            $table->text('request_note')->nullable();     // customer-visible replacement request
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['pharmacy_id', 'type', 'version']);
        });
        DB::statement("ALTER TABLE pharmacy_documents ADD CONSTRAINT pharmacy_documents_type_check CHECK (type IN ('commercial_registration','commercial_license','establishment_registration','pharmacy_license'))");
        DB::statement("ALTER TABLE pharmacy_documents ADD CONSTRAINT pharmacy_documents_status_check CHECK (status IN ('submitted','replacement_requested','accepted','superseded'))");

        Schema::create('pharmacy_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();           // shown to the pharmacy
            $table->text('internal_note')->nullable();    // staff only
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('pharmacy_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('staff_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60)->index();
            $table->string('permission', 60)->index();    // staff permission needed to see it
            $table->json('data');
            $table->string('url');
            $table->foreignId('pharmacy_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->timestamp('read_at')->nullable()->index();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80)->index();
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->text('note')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'settings', 'staff_notifications', 'pharmacy_notes', 'pharmacy_status_changes', 'pharmacy_documents'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['pharmacy_id']));
        Schema::dropIfExists('pharmacies');
    }
};
