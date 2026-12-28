<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->timestamp('break_out_at')->nullable()->after('clock_in_photo_path');
            $table->decimal('break_out_lat', 10, 7)->nullable()->after('break_out_at');
            $table->decimal('break_out_lng', 10, 7)->nullable()->after('break_out_lat');
            $table->unsignedInteger('break_out_accuracy')->nullable()->after('break_out_lng');
            $table->string('break_out_photo_path')->nullable()->after('break_out_accuracy');

            $table->timestamp('break_in_at')->nullable()->after('break_out_photo_path');
            $table->decimal('break_in_lat', 10, 7)->nullable()->after('break_in_at');
            $table->decimal('break_in_lng', 10, 7)->nullable()->after('break_in_lat');
            $table->unsignedInteger('break_in_accuracy')->nullable()->after('break_in_lng');
            $table->string('break_in_photo_path')->nullable()->after('break_in_accuracy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropColumn([
                'break_out_at',
                'break_out_lat',
                'break_out_lng',
                'break_out_accuracy',
                'break_out_photo_path',
                'break_in_at',
                'break_in_lat',
                'break_in_lng',
                'break_in_accuracy',
                'break_in_photo_path',
            ]);
        });
    }
};
