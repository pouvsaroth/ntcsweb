<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentEducationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Models\StudentEducation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Students > Education history tab: add, change or delete one school at a time.
 * The list itself is GET students?filter[studying]=1&include=educations.
 * All three follow students.update, like the schools on the student form.
 */
final class StudentEducationController extends Controller
{
    public function store(Request $request, Student $student): JsonResponse
    {
        $this->authorize('update', $student);

        return ApiResponse::created(new StudentEducationResource($student->educations()->create($this->validated($request))));
    }

    public function update(Request $request, Student $student, StudentEducation $education): JsonResponse
    {
        $this->authorize('update', $student);
        abort_unless($education->student_id === $student->id, 404);
        $education->update($this->validated($request));

        return ApiResponse::success(new StudentEducationResource($education));
    }

    public function destroy(Student $student, StudentEducation $education): JsonResponse
    {
        $this->authorize('update', $student);
        abort_unless($education->student_id === $student->id, 404);
        $education->delete();

        return ApiResponse::noContent();
    }

    /**
     * Same rules as `educations.*` in UpdateStudentRequest.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'school_name' => ['required', 'string', 'max:200'],
            'address' => ['required', 'string', 'max:225'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'skill' => ['required', 'string', 'max:200'],
            'detail' => ['required', 'string', 'max:500'],
        ]);
    }
}
