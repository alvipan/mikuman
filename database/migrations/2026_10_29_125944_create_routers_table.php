
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routers', function (Blueprint $table) {
            $table->ulid('id')->primary();

            // Router type
            $table->enum('type', ['server', 'nas'])->default('nas');

            // General information
            $table->string('name');

            // NAS -> RADIUS Server
            $table->foreignUlid('server_id')
                ->nullable()
                ->constrained('routers')
                ->restrictOnDelete();

            $table->enum('protocol', ['http', 'https', 'udp', 'radsec'])->nullable();
            $table->string('address')->nullable();
            $table->unsignedInteger('port')->nullable();

            // Server API connection
            $table->string('username')->nullable();
            $table->text('password')->nullable();

            // NAS RADIUS configuration
            $table->text('shared_secret')->nullable();
            $table->unsignedSmallInteger('coa_port')->nullable()->default(3799);

            // Status
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();

            $table->timestamps();

            $table->index(['type', 'is_active']);
            $table->index('server_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routers');
    }
};
