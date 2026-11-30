<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index `order_items.code`, dibaca tiap kali kode dibuat (cek unik) dan tiap
 * kali booth memvalidasi kupon. Tanpa index keduanya full table scan, jadi
 * makin lambat seiring tabel tumbuh.
 *
 * Bukan unique index: item printType 111 semuanya memakai sentinel
 * '000000000', jadi nilai itu memang berulang. Keunikan kode asli dijaga di
 * TransactionCodeGenerator.
 */
return new class extends Migration
{
    private const INDEX = 'order_items_code_index';

    public function up(): void
    {
        if (! Schema::hasColumn('order_items', 'code') || $this->indexExists()) {
            return;
        }

        Schema::table('order_items', function (Blueprint $table): void {
            $table->index('code', self::INDEX);
        });
    }

    public function down(): void
    {
        if (! $this->indexExists()) {
            return;
        }

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
        });
    }

    private function indexExists(): bool
    {
        return collect(Schema::getIndexes('order_items'))
            ->contains(fn (array $index): bool => $index['name'] === self::INDEX);
    }
};
