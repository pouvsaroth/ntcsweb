<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\StudentEvaluationAnswer;
use App\Models\StudentEvaluationQuestion as Question;
use App\Models\StudentEvaluationRound;
use App\Services\StudentEvaluation\EvaluationResults;
use App\Services\StudentEvaluation\EvaluationSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Staff self-service: what students said about me as a teacher. Only rounds
 * that have closed, and only totals and comments — never who said what,
 * nor the class of a comment. Identity-gated through `$user->staff`; no
 * permission is required or checked here.
 */
final class MyStudentEvaluationResultController extends Controller
{
    public function index(Request $request, EvaluationResults $results, EvaluationSubmission $submission): JsonResponse
    {
        $staff = $request->user()?->staff;
        if ($staff === null) {
            throw ValidationException::withMessages(['staff' => 'This account is not linked to a staff record.']);
        }

        $roundIds = StudentEvaluationAnswer::query()
            ->join('student_evaluation_responses as r', 'r.id', '=', 'student_evaluation_answers.student_evaluation_response_id')
            ->where('student_evaluation_answers.target', Question::TARGET_TEACHER)
            ->where('student_evaluation_answers.target_id', $staff->id)
            ->distinct()
            ->pluck('r.student_evaluation_round_id');

        $rounds = StudentEvaluationRound::query()
            ->whereIn('id', $roundIds)
            ->whereDate('closes_on', '<', $submission->today())
            ->orderByDesc('closes_on')->orderByDesc('id')
            ->limit(24)
            ->get()
            ->map(function (StudentEvaluationRound $round) use ($results, $staff) {
                $built = $results->build($round, false, $staff->id);
                $mine = $built['targets']->{Question::TARGET_TEACHER}[0] ?? null;

                return [...$built['round'], 'responses' => $mine['responses'] ?? 0, 'average' => $mine['average'] ?? null, 'questions' => $mine['questions'] ?? []];
            })
            ->values();

        return ApiResponse::success($rounds);
    }
}
