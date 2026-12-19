<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Fund;
use App\Services\Fund\FundUnpaidDutyReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Fund > Reports > Unpaid duty: duty providers' months not fully given (FundUnpaidDutyReport). */
final class FundUnpaidDutyController extends Controller
{
    public function index(Request $request, FundUnpaidDutyReport $report): JsonResponse
    {
        return ApiResponse::success($report->build($this->filters($request)));
    }

    public function excel(Request $request, FundUnpaidDutyReport $report): Response
    {
        $bytes = $report->excel($report->build($this->filters($request)));

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="fund-unpaid-duty-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }

    /** Who has not paid yet (or, with paid=1, who has paid in full), by name then month, as a PDF (FundUnpaidDutyReport::pdf). */
    public function pdf(Request $request, FundUnpaidDutyReport $report): Response
    {
        $filters = $this->filters($request);
        $extra = $request->validate(['fund_type_name' => ['nullable', 'string', 'max:100'], 'paid' => ['nullable', 'boolean']]);
        $filters['fund_type_name'] = $extra['fund_type_name'] ?? null;
        $paid = $request->boolean('paid');
        if ($paid) {
            $filters['include_paid'] = true;
        }
        $bytes = $report->pdf($report->build($filters), $filters, $paid);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="fund-'.($paid ? 'paid' : 'unpaid').'-duty-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $this->authorize('viewAny', Fund::class);

        return $request->validate([
            'from_month' => ['nullable', 'date_format:Y-m'],
            'to_month' => ['nullable', 'date_format:Y-m'],
            'fund_type' => ['nullable', 'string', 'max:50'],
            'fund_id' => ['nullable', 'integer'],
            'fund_provider_id' => ['nullable', 'integer'],
            // Money in: a month still to come can be listed too.
            'include_future' => ['nullable', 'boolean'],
            // Money in: the duty providers who already gave in full too (status "paid").
            'include_paid' => ['nullable', 'boolean'],
        ]);
    }
}
