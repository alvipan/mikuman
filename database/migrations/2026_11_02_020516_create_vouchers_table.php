<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();

            $table->ulid('batch_id')->nullable();

            $table->foreignUlid('server_id')
                ->constrained('routers')
                ->cascadeOnDelete();

            $table->foreignId('package_id')
                ->constrained('packages')
                ->restrictOnDelete();

            $table->foreignId('reseller_id')
                ->nullable()
                ->constrained('resellers')
                ->restrictOnDelete();

            // Identitas voucher
            $table->string('username')->unique();
            $table->string('password')->nullable();

            // Status voucher
            $table->enum('status', [
                'used',
                'unused',
                'active',
                'expired',
                'disabled',
            ])->default('unused');

            $table->timestamp('synced_at')->nullable();
            $table->string('sync_error')->nullable();

            // Masa aktif
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expired_at')->nullable();

            // Informasi penggunaan
            $table->timestamp('last_seen_at')->nullable();

            // Informasi penjualan
            $table->decimal('base_price', 12, 2)->default(0);
            $table->decimal('selling_price', 12, 2)->default(0);

            $table->timestamps();

            $table->index(
                ['server_id', 'batch_id'],
                'vouchers_server_batch_index'
            );
            $table->index(['server_id', 'status']);
            $table->index(['server_id', 'package_id']);
            $table->index(['server_id', 'reseller_id']);
            $table->index(['server_id', 'expired_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
