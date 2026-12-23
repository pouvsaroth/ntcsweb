<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tenant-owned. One item and quantity of a PartyStockMove. */
#[Fillable(['party_stock_move_id', 'party_stock_item_id', 'quantity', 'note'])]
class PartyStockMoveLine extends Model
{
    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2'];
    }

    /** @return BelongsTo<PartyStockMove, $this> */
    public function move(): BelongsTo
    {
        return $this->belongsTo(PartyStockMove::class, 'party_stock_move_id');
    }

    /** @return BelongsTo<PartyStockItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PartyStockItem::class, 'party_stock_item_id');
    }
}
