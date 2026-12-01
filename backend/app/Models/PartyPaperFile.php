<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tenant-owned. One private scan / photo (on the `local` disk) of a PartyPaper. */
#[Fillable(['party_paper_id', 'file_path', 'file_name', 'mime', 'size', 'uploaded_by'])]
class PartyPaperFile extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['party_paper_id' => 'integer', 'size' => 'integer'];
    }

    /** @return BelongsTo<PartyPaper, $this> */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(PartyPaper::class, 'party_paper_id');
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }

    public function auditDisplayName(): string
    {
        return (string) $this->file_name;
    }
}
