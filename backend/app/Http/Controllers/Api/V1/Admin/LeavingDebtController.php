<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Invoice;
use App\Models\Student;
use App\Services\Billing\LeavingDebts;
use App\Support\Authorization\ClassAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What students who leave still owe — see LeavingDebts. */
final class LeavingDebtController extends Controller
{
    public function __construct(private readonly LeavingDebts $debts) {}

    /** Invoices > Left but still owes. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);

        return ApiResponse::success($this->debts->students($request->user()));
    }

    /** One student's unpaid invoices, for the windows that change their status. */
    public function show(Request $request, Student $student, ClassAccess $access): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        abort_unless($access->canSeeStudent($request->user(), $student), 403);

        return ApiResponse::success($this->debts->unpaid($student));
    }
}
