<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('softfile_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();               // the /s/{code} link on the print
            $table->string('folder_id', 80)->unique();          // the session's Google Drive folder
            $table->string('session_name', 120)->nullable();    // Drive folder name
            $table->string('machine', 80)->nullable();
            $table->string('outlet', 120)->nullable();
            $table->timestamp('expires_at')->index();            // removed from Drive after this
            $table->timestamp('held_until')->nullable();         // a member keeps it until then
            $table->foreignId('member_id')->nullable()
                ->constrained('customer_memberships')->nullOnDelete();
            $table->timestamp('deleted_at')->nullable()->index(); // the booth removed the folder
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('softfile_sessions');
    }
};
