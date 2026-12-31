<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Codes made at once on "Bulk Kode" for a CGV site or an event (see App\Services\BulkCodeService).
 */
class CodeBatch extends Model
{
    public const KINDS = ['cgv' => 'CGV', 'event' => 'Event'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'print_count' => 'integer',
            'quantity' => 'integer',
            'deleted_count' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
