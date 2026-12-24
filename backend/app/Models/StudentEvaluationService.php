<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant-owned. Student evaluation > Services: a service students rate with
 * the form's "service" questions, e.g. Reception, Cashier, IT support.
 * Students rate every active one.
 *
 * @property string $name
 * @property bool $is_active
 */
#[Fillable(['name', 'description', 'is_active', 'sort_order'])]
class StudentEvaluationService extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function auditModule(): string
    {
        return 'Student Evaluation';
    }

    public function auditDisplayName(): string
    {
        return 'Evaluation service';
    }
}
