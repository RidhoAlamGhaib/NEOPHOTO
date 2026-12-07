<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Selfie absen disimpan di disk privat server, bukan di docroot, jadi yang
 * masuk ke database hanya path relatifnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendances', 'clock_in_photo_path')) {
                $table->string('clock_in_photo_path')->nullable();
            }

            if (! Schema::hasColumn('attendances', 'clock_out_photo_path')) {
                $table->string('clock_out_photo_path')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            foreach (['clock_in_photo_path', 'clock_out_photo_path'] as $column) {
                if (Schema::hasColumn('attendances', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
