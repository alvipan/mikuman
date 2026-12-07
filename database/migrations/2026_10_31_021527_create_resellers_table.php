
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resellers', function (Blueprint $table) {
            $table->id();

            $table->foreignUlid('server_id')
                ->constrained('routers')
                ->cascadeOnDelete();

            $table->string('name');
            $table->string('username')->unique();
            $table->string('password');

            $table->string('phone')->nullable();
            $table->text('address')->nullable();

            $table->decimal('credit_limit', 12, 2)
                ->default(500000);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['server_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resellers');
    }
};
