<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secrets', function (Blueprint $table) {
            $table->ulid('id')->primary();

            $table->foreignUlid('server_id')
                ->constrained('routers')
                ->cascadeOnDelete();

            $table->foreignId('package_id')
                ->nullable()
                ->constrained('packages')
                ->nullOnDelete();

            $table->string('username');
            $table->text('password');

            $table->string('name')->nullable();
            $table->string('service')->default('pppoe');
            $table->string('profile')->nullable();

            // Langganan
            $table->date('started_at');
            $table->unsignedTinyInteger('billing_day');
            $table->date('next_due_at');

            // Isolasi
            $table->timestamp('isolated_at')->nullable();

            // Status akun
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['server_id', 'username']);
            $table->index(['server_id', 'next_due_at']);
            $table->index(['server_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secrets');
    }
};
