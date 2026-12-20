<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Auth\StaffLoginAccessService;
use App\Support\Audit\AuditAction;
use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Every non-student personnel record — teaching and non-teaching alike
 * (Teacher, Accountant, HR, Librarian, IT Officer, ...). A "teacher" is a
 * Staff member whose Position carries the Teacher role (see
 * Position::teacherPositionIds() — not "named 'Teacher'" literally, a
 * school's position titles are free text) — SchoolClass::teachers()/
 * assistantTeachers() belong-to-many this model, filtered to those
 * positions at the request-validation layer (StoreSchoolClassRequest).
 *
 * `user_id` is null for staff saved without a login ("Create login" not
 * ticked). StaffController::store() and StaffLoginCreator set it, deriving
 * the role from `position.role`, never accepting one from the request. See
 * Fillable: `user_id` is deliberately absent, so a client can never point a
 * Staff row at an arbitrary existing user by shape of the request body alone.
 *
 * Field shape (name split, structured address, social contacts, ID/photo)
 * deliberately mirrors Student's legacy-migration fields — see the migration
 * that introduced these columns for the exact correspondence. `photo_path`,
 * `national_id_photo_path`, and `profile_color` are also excluded from
 * Fillable for the same reason `user_id` is: they are system-set only, via
 * forceFill in StaffController, never accepted from a request body.
 *
 * @property int|null $user_id
 * @property int $position_id
 * @property string $employee_code
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $phone
 * @property string|null $photo_path
 * @property string $status
 */
#[Fillable([
    'position_id', 'employee_code', 'first_name', 'last_name', 'other_name',
    'gender', 'date_of_birth', 'birth_place', 'national_id',
    'email', 'phone', 'house_no', 'street_no', 'village_code',
    'facebook', 'telegram', 'other_contact', 'hire_date', 'status',
    'branch_id', 'department_id', 'team_id', 'job_grade_id', 'job_level_id', 'reports_to_staff_id',
])]
class Staff extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /** @use HasFactory<StaffFactory> */
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PROBATION = 'probation';

    public const STATUS_ON_LEAVE = 'on_leave';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_RESIGNED = 'resigned';

    public const STATUS_TERMINATED = 'terminated';

    public const STATUS_RETIRED = 'retired';

    /** The full selectable set — see StaffController::changeStatus() and StaffStatusHistory. */
    public const STATUSES_MANAGEABLE = [
        self::STATUS_ACTIVE, self::STATUS_PROBATION, self::STATUS_ON_LEAVE, self::STATUS_SUSPENDED,
        self::STATUS_RESIGNED, self::STATUS_TERMINATED, self::STATUS_RETIRED,
    ];

    /** Still working here — the ones an org chart shows (same set StaffLoginAccessService lets sign in). */
    public const STATUSES_WORKING = [self::STATUS_ACTIVE, self::STATUS_PROBATION, self::STATUS_ON_LEAVE];

    protected $connection = 'tenant';

    protected $table = 'staff';

    /**
     * Set by StaffController::changeStatus() immediately before calling
     * update(), purely so auditDescriptionForChange() below can include the
     * reason — never persisted, never touches the `staff` table. Mirrors
     * Enrollment::$auditReason.
     */
    public ?string $auditReason = null;

    /**
     * `user_id` is excluded from $fillable (see the class docblock), so a
     * plain `fill()` — which is what a factory's constructor call and every
     * mass-assignment path use — would trip Model::shouldBeStrict()'s
     * mass-assignment guard for it. Declaring the PHP-level default here,
     * the same trick Teacher/Student use for their `status` default, gives
     * every fresh instance a real (null) value without going through fill()
     * at all; StaffController::store() sets the real one via forceFill.
     */
    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'user_id' => null,
    ];

    protected function casts(): array
    {
        return [
            // Cast explicitly (not left to PHP's loose typing) because
            // auditLabels() below passes this straight into a `?int`-typed
            // closure — PDO pgsql returns integer columns as strings, which
            // trips under strict_types without this.
            'position_id' => 'integer',
            'branch_id' => 'integer',
            'department_id' => 'integer',
            'team_id' => 'integer',
            'job_grade_id' => 'integer',
            'job_level_id' => 'integer',
            'reports_to_staff_id' => 'integer',
            'hire_date' => 'date',
            'date_of_birth' => 'date',
        ];
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path !== null ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function nationalIdPhotoUrl(): ?string
    {
        return $this->national_id_photo_path !== null ? Storage::disk('public')->url($this->national_id_photo_path) : null;
    }

    public function signatureUrl(): ?string
    {
        return $this->signature_path !== null ? Storage::disk('public')->url($this->signature_path) : null;
    }

    /** Their bank KHQR image, uploaded by themselves — see StaffBankQrController. */
    public function bankQrUrl(): ?string
    {
        return $this->bank_qr_path !== null ? Storage::disk('public')->url($this->bank_qr_path) : null;
    }

    /** Absolute filesystem path to the signature, for the PDF renderer (Browsershot) — see Tenant::logoPath()'s own docblock. */
    public function signaturePath(): ?string
    {
        if ($this->signature_path === null) {
            return null;
        }

        $path = Storage::disk('public')->path($this->signature_path);

        return is_file($path) ? $path : null;
    }

    protected static function booted(): void
    {
        // Every new staff member's first Position history row, from their
        // hire date (or the day they are added) — on the model so every way
        // of adding staff (the form, hiring, party people, demos) gets it.
        static::created(function (self $staff) {
            if ($staff->position_id !== null) {
                StaffPositionHistory::query()->create([
                    'staff_id' => $staff->getKey(),
                    'position_id' => $staff->position_id,
                    'start_date' => ($staff->hire_date ?? $staff->created_at ?? now())->toDateString(),
                    'changed_by' => auth()->id(),
                ]);
            }
        });

        // Only working staff (Active/Probation/On leave) may log in — see
        // StaffLoginAccessService::CAN_LOG_IN. On the
        // model so every path (status menu, quick edit, create, linking a
        // login later) is covered; deferred to commit so a rolled-back change
        // never touches the (central) user row.
        static::saved(function (self $staff) {
            if ($staff->wasRecentlyCreated || $staff->wasChanged(['status', 'user_id'])) {
                DB::connection('tenant')->afterCommit(fn () => app(StaffLoginAccessService::class)->sync($staff));
            }

            // Fund > Providers added from this staff member follow their name, gender and phone.
            if ($staff->wasChanged(['first_name', 'last_name', 'gender', 'phone'])) {
                FundProvider::syncFromStaff($staff);
            }
        });

        // Mirrors Student: a soft-deleted staff member still holds all three
        // files (recoverable); only a real, permanent removal takes them too.
        static::forceDeleted(function (self $staff) {
            if ($staff->photo_path !== null) {
                Storage::disk('public')->delete($staff->photo_path);
            }

            if ($staff->national_id_photo_path !== null) {
                Storage::disk('public')->delete($staff->national_id_photo_path);
            }

            if ($staff->signature_path !== null) {
                Storage::disk('public')->delete($staff->signature_path);
            }

            if ($staff->bank_qr_path !== null) {
                Storage::disk('public')->delete($staff->bank_qr_path);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** Where this person sits in HRM > Organization Management — all optional. */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class);
    }

    /** Basic salary over time (HRM > Payroll) — see StaffSalary::scopeEffectiveOn(). */
    public function salaries(): HasMany
    {
        return $this->hasMany(StaffSalary::class);
    }

    public function jobGrade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class);
    }

    public function jobLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class);
    }

    /** Their reporting manager — another staff member. */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_staff_id');
    }

    /** Everyone who reports to this person. */
    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reports_to_staff_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(StaffStatusHistory::class);
    }

    /** HRM > Staff > Education: schools and universities. */
    public function educations(): HasMany
    {
        return $this->hasMany(StaffEducation::class, 'staff_id');
    }

    /**
     * Classes this staff member is assigned to teach, as either the main
     * teacher or an assistant — meaningful only when their Position carries
     * the Teacher role (see Position::teacherPositionIds()), same as
     * SchoolClass::teachingStaff(). Membership is what AttendancePolicy::
     * view() checks to let a teacher view one record for a class they teach
     * without the broad `attendance.view` permission — recording attendance
     * itself no longer narrows by this (see SchoolClassPolicy::
     * recordAttendance()): any `attendance.create`/`update` holder may
     * record for any class.
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'class_teachers', 'staff_id', 'class_id')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Leaves out Political Party people (candidates and agents, by their
     * position): they are in HRM > Staff but don't work here, so attendance,
     * leave, payroll, the org chart and staff pickers skip them. Someone in
     * an employee position who is also a candidate stays in.
     *
     * @param  Builder<static>  $query
     */
    public function scopeEmployees(Builder $query): void
    {
        $query->whereNotIn('position_id', Position::query()->withTrashed()->whereNotNull('party_role')->select('id'));
    }

    /**
     * Staff who have resigned: status Resigned, or an approved resignation
     * request (approving one doesn't change the status). Kept out of a
     * class's Teacher / Assistant Teacher lists.
     *
     * @return list<int>
     */
    public static function resignedIds(): array
    {
        $byStatus = static::query()->where('status', self::STATUS_RESIGNED)->pluck('id');
        $byRequest = ResignationRequest::query()->where('status', ResignationRequest::STATUS_APPROVED)->pluck('staff_id');

        return $byStatus->merge($byRequest)->unique()->values()->all();
    }

    public function auditModule(): string
    {
        return 'Staff';
    }

    public function auditDisplayName(): string
    {
        return $this->employee_code ?: $this->fullName();
    }

    /**
     * @return array<string, callable(mixed): (string|null)>
     */
    protected function auditLabels(): array
    {
        return [
            'position_id' => fn (?int $id) => $id !== null ? Position::query()->find($id)?->name : null,
            'branch_id' => fn (?int $id) => $id !== null ? Branch::query()->find($id)?->name : null,
            'department_id' => fn (?int $id) => $id !== null ? Department::query()->find($id)?->name : null,
            'team_id' => fn (?int $id) => $id !== null ? Team::query()->find($id)?->name : null,
            'job_grade_id' => fn (?int $id) => $id !== null ? JobGrade::query()->find($id)?->name : null,
            'job_level_id' => fn (?int $id) => $id !== null ? JobLevel::query()->find($id)?->name : null,
            'reports_to_staff_id' => fn (?int $id) => $id !== null ? self::query()->find($id)?->fullName() : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $dirty
     */
    protected function auditActionForDirty(array $dirty): string
    {
        return match (true) {
            array_key_exists('position_id', $dirty) => AuditAction::POSITION_CHANGE,
            array_key_exists('status', $dirty) => AuditAction::STATUS_CHANGE,
            default => AuditAction::UPDATE,
        };
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    protected function auditDescriptionForChange(string $action, array $old, array $new): ?string
    {
        return match ($action) {
            AuditAction::POSITION_CHANGE => "Changed staff position from {$old['position_label']} to {$new['position_label']}",
            AuditAction::STATUS_CHANGE => "Changed staff {$this->auditDisplayName()} status from {$old['status']} to {$new['status']}"
                .($this->auditReason ? ": {$this->auditReason}" : ''),
            default => null,
        };
    }
}
