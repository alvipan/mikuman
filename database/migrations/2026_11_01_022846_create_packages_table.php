<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();

            $table->foreignUlid('server_id')
                ->constrained('routers')
                ->cascadeOnDelete();

            $table->string('name');
            $table->enum('type', ['hotspot', 'pppoe'])->default('hotspot');
            $table->string('profile_name');

            // Atribut teknis User Manager
            $table->string('rate_limit')->nullable();
            $table->unsignedInteger('shared_users')->default(1);
            $table->string('validity')->nullable();

            // Atribut keuangan
            $table->decimal('base_price', 12, 2)->default(0);
            $table->decimal('selling_price', 12, 2)->default(0);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['server_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
