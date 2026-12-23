<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant-owned. Political Party > Gift stock: one thing the party keeps in
 * stock (rice, skirts, soy sauce ...), counted in its `unit`. Its stock is
 * what came in minus what went out (PartyStockService::balances()).
 *
 * @property string $name
 * @property string $unit
 * @property string $status
 */
#[Fillable(['name', 'unit', 'category', 'note', 'status', 'created_by'])]
class PartyStockItem extends Model
{
    use Auditable;

    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    public const STATUSES = [self::ACTIVE, self::INACTIVE];

    protected $connection = 'tenant';

    /** @return HasMany<PartyStockMoveLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PartyStockMoveLine::class);
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }

    public function auditDisplayName(): string
    {
        return $this->name;
    }
}
