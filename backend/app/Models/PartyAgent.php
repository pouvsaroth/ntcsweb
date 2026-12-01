<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned. Political Party > Candidates & Agents, Agents: an HRM staff
 * member (an employee, or someone in a party position) who is the party's
 * polling and counting agent in a commune, at an election office, for an
 * election year.
 */
#[Fillable(['election_year', 'province_id', 'district_id', 'commune_id', 'village_id', 'staff_id', 'address', 'joined_on', 'office_code', 'remark'])]
class PartyAgent extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return [
            'election_year' => 'integer',
            'province_id' => 'integer',
            'district_id' => 'integer',
            'commune_id' => 'integer',
            'village_id' => 'integer',
            'joined_on' => 'date',
            'staff_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }
}
