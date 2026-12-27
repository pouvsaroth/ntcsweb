<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentGuardianResource;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Models\StudentGuardian;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Students > Guardians tab: add, change or delete one guardian at a time.
 * The list itself is GET students?filter[studying]=1&include=guardians.
 * All three follow students.update, like the guardians on the student form.
 */
final class StudentGuardianController extends Controller
{
    public function store(Request $request, Student $student): JsonResponse
    {
        $this->authorize('update', $student);

        return ApiResponse::created(new StudentGuardianResource($student->guardians()->create($this->validated($request))));
    }

    public function update(Request $request, Student $student, StudentGuardian $guardian): JsonResponse
    {
        $this->authorize('update', $student);
        abort_unless($guardian->student_id === $student->id, 404);
        $guardian->update($this->validated($request));

        return ApiResponse::success(new StudentGuardianResource($guardian));
    }

    public function destroy(Student $student, StudentGuardian $guardian): JsonResponse
    {
        $this->authorize('update', $student);
        abort_unless($guardian->student_id === $student->id, 404);
        $guardian->delete();

        return ApiResponse::noContent();
    }

    /**
     * Same rules as `guardians.*` in UpdateStudentRequest.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'guardian_name' => ['required', 'string', 'max:100'],
            'guardian_type' => ['required', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:200'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email:rfc', 'max:50'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
