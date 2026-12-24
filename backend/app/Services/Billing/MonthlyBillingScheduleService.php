<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Enrollment;
use App\Models\Invoice;
use App\Support\Billing\InvoiceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The shared "which enrollments are billed monthly, and when is each one's
 * next payment due" query — backs the admin Monthly Invoice tab
 * (MonthlyInvoiceController), the dashboard alert widget, and each student's
 * own payment-due popup (MyMonthlyPaymentAlertController). One place for the
 * date math so all three can never drift apart.
 *
 * `next_payment_date` isn't a stored column anywhere: it's derived as
 * Enrollment::studyStart() + N months, where N is how many monthly invoices have been
 * issued for that enrollment so far (the initial enrollment invoice counts
 * as month 1, so a freshly-enrolled student's next payment is due exactly
 * one month after they started). Recording a new monthly invoice next month
 * bumps N and pushes this forward automatically — nothing to reconcile.
 */
final class MonthlyBillingScheduleService
{
    /**
     * @return Builder<Enrollment>
     */
    public function query(): Builder
    {
        return Enrollment::query()
            // Billed monthly on this enrollment, or carried on from an earlier
            // one (a monthly student's next course — EnrollmentService::continueMonthly()).
            ->where(fn (Builder $q) => $q
                ->whereHas('invoiceItems.invoice', fn (Builder $i) => $i->where('payment_type', 'monthly'))
                ->orWhere('billing_months_before', '>', 0))
            // An enrollment carried on to a new course is listed as that new one.
            ->whereDoesntHave('continuation')
            ->with([
                'student', 'schoolClass', 'coursePackage',
                // Newest first, so the latest one is simply `->first()` —
                // backs the "reprint invoice" action on the Monthly Invoice
                // tab (see MonthlyInvoiceResource::toArray()).
                'invoiceItems' => function ($query) {
                    $query->whereHas('invoice', fn (Builder $q) => self::counted($q))
                        ->with('invoice')
                        ->latest('id');
                },
            ])
            ->withCount(['invoiceItems as monthly_invoices_count' => function (Builder $q) {
                $q->whereHas('invoice', fn (Builder $q2) => self::counted($q2));
            }]);
    }

    /**
     * A monthly invoice that counts as one month billed: a cancelled or
     * void one doesn't, so voiding a "Next invoice" made by mistake puts
     * the next payment back where it was.
     *
     * @param  Builder<Invoice>  $invoices
     * @return Builder<Invoice>
     */
    public static function counted(Builder $invoices): Builder
    {
        return $invoices->where('payment_type', 'monthly')->whereNotIn('status', [InvoiceStatus::CANCELLED, InvoiceStatus::VOID]);
    }

    /**
     * Sets the `next_payment_date` attribute on each enrollment in place —
     * every caller must have eager-loaded `monthly_invoices_count` via
     * query() above first.
     *
     * @param  iterable<Enrollment>  $enrollments
     */
    public function annotate(iterable $enrollments): void
    {
        foreach ($enrollments as $enrollment) {
            $enrollment->setAttribute('next_payment_date', $this->nextPaymentDate($enrollment));
        }
    }

    public function nextPaymentDate(Enrollment $enrollment): ?string
    {
        // Carried on from an earlier course: the cycle keeps its first start
        // date, and the months billed before count too.
        $start = $enrollment->billing_start_on ?? $enrollment->studyStart();

        return $start?->copy()
            ->addMonths(max(1, (int) $enrollment->monthly_invoices_count + (int) $enrollment->billing_months_before))
            ->toDateString();
    }

    /**
     * Every monthly-billed, currently-active enrollment whose next payment
     * is already due or falls within `$withinDays` — the set the dashboard
     * widget and the student popup both alert on.
     *
     * @return Collection<int, Enrollment>
     */
    public function due(int $withinDays): Collection
    {
        $threshold = now()->addDays($withinDays)->toDateString();

        $enrollments = $this->query()->active()->get();
        $this->annotate($enrollments);

        return $enrollments
            ->filter(fn (Enrollment $enrollment) => $enrollment->next_payment_date !== null && $enrollment->next_payment_date <= $threshold)
            ->sortBy('next_payment_date')
            ->values();
    }
}
