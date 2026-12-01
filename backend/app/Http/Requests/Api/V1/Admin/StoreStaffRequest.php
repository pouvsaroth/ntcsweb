<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\Admin\Concerns\ValidatesStaffOrganization;
use App\Models\Staff;
use App\Rules\UniqueAccountIdentity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Deliberately has no `role`/`role_id` field. The role is always derived
 * server-side from `position_id` (see StaffController::store()) — accepting
 * one here would let a client hand-pick their own privileges.
 *
 * Also has no `profile_color` field — it is always server-generated (see
 * StaffController::profileColorFor()), never accepted from a request.
 *
 * No `employee_code` field either — always server-generated (see
 * StaffIdGenerator), same treatment as Student's `student_code`.
 */
class StoreStaffRequest extends FormRequest
{
    use ValidatesStaffOrganization;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Staff::class) ?? false;
    }

    public function rules(): array
    {
        return [
            // Must belong to this school — route-model binding also enforces
            // this via Position's own tenant scope, but a request-level 404
            // reads better than a policy-layer one for a bad foreign key.
            'position_id' => ['required', Rule::exists('tenant.positions', 'id')],

            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            // The legacy system's "alias/nickname" field — optional.
            'other_name' => ['nullable', 'string', 'max:255'],

            'gender' => ['nullable', 'string', 'max:10'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'national_id' => ['nullable', 'string', 'max:50'],
            // Same shape as Student's photo upload — see StoreStudentRequest.
            'national_id_photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:10240'],

            // "Create login": on unless sent as off. The phone is the login's
            // sign-in (see StaffController::store()), so it is only required,
            // and only has to be unused, when a login is made.
            'create_login' => ['sometimes', 'boolean'],
            'phone' => $this->createsLogin()
                ? ['required', 'string', 'max:32', UniqueAccountIdentity::phone()]
                : ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email:rfc', 'max:255', ...($this->createsLogin() ? [UniqueAccountIdentity::email()] : [])],

            // Structured to match the legacy system's address shape — see
            // the restructuring migration for the full field-by-field
            // correspondence. `village_code` is free text (not a foreign
            // key), resolved via GET /geo/lookup, same convention as Student.
            'house_no' => ['nullable', 'string', 'max:10'],
            'street_no' => ['nullable', 'string', 'max:10'],
            'village_code' => ['nullable', 'string', 'max:20'],

            'facebook' => ['nullable', 'string', 'max:255'],
            'telegram' => ['nullable', 'string', 'max:255'],
            'other_contact' => ['nullable', 'string', 'max:255'],

            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:10240'],
            'signature' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:10240'],

            'hire_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(Staff::STATUSES_MANAGEABLE)],

            ...$this->organizationRules(),
        ];
    }

    public function createsLogin(): bool
    {
        return $this->boolean('create_login', true);
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateOrganization($validator, null);
    }
}
