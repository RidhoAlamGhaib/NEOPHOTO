<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per QRIS payment BCA reports to /openapi/v1.0/qr/qr-mpm-notify.
     * partner_reference_no is the booth's order id (partnerReferenceNo sent when the QR was made).
     * Skipped when the table already exists (made earlier from migration_004_bca_qris.sql).
     */
    public function up(): void
    {
        if (Schema::hasTable('bca_qris_notifications')) {
            return;
        }

        Schema::create('bca_qris_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('partner_reference_no', 64)->unique('bca_qris_partner_ref_unique');
            $table->string('reference_no', 64)->nullable();
            $table->string('status', 4);
            $table->string('status_desc', 64)->nullable();
            $table->integer('amount')->nullable();
            $table->string('approval_code', 32)->nullable();
            $table->string('external_id', 64)->nullable();
            $table->text('payload')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bca_qris_notifications');
    }
};
