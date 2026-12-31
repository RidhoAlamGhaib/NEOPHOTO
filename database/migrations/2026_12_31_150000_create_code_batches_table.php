<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Bulk Kode" (superadmin): many codes at once for a CGV site or an event.
     * code_batches: one row per batch. orders.code_batch_id: which batch made the order,
     * so a batch can be exported or its unused codes deleted.
     */
    public function up(): void
    {
        Schema::create('code_batches', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name', 60);
            $table->string('note', 120)->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('print_type', 20)->nullable();
            $table->unsignedSmallInteger('print_count')->default(1);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('deleted_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('code_batch_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['code_batch_id']);
            $table->dropColumn('code_batch_id');
        });
        Schema::dropIfExists('code_batches');
    }
};
