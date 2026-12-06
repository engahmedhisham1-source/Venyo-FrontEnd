<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InvoiceController extends BaseController
{
    /**
     * List all invoices with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Invoice::with(['restaurant.owner', 'subscription.plan']);

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by restaurant
        if ($request->filled('restaurant_id')) {
            $query->where('restaurant_id', $request->restaurant_id);
        }

        // Filter by date range
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [$request->start_date, $request->end_date]);
        }

        $invoices = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($invoices, 'Invoices retrieved successfully');
    }

    /**
     * Show invoice details.
     */
    public function show(int $id): JsonResponse
    {
        $invoice = Invoice::with([
            'restaurant.owner',
            'subscription.plan',
            'promotion.template',
            'transactions' => function ($query) {
                $query->orderBy('created_at', 'desc');
            }
        ])->find($id);

        if (!$invoice) {
            return $this->error('Invoice not found', 404);
        }

        return $this->success($invoice, 'Invoice details retrieved successfully');
    }

    /**
     * Approve pending invoice (mark as paid).
     */
    public function approve(int $id): JsonResponse
    {
        $invoice = Invoice::with(['subscription.plan', 'promotion.restaurant', 'restaurant'])->findOrFail($id);

        if ($invoice->status === 'paid') {
            return $this->error('Invoice is already paid', 422);
        }

        $invoice->update([
            'status' => 'paid',
            'paid_at' => now()
        ]);

        Log::channel('billing')->info('INVOICE_APPROVED', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'amount' => $invoice->amount,
            'restaurant_id' => $invoice->restaurant_id,
            'restaurant_name' => $invoice->restaurant?->name_en,
            'admin_id' => auth()->id(),
            'admin_name' => auth()->user()?->name,
            'type' => $invoice->subscription_id ? 'subscription' : 'promotion',
        ]);

        // Activate the subscription if pending and set dates
        if ($invoice->subscription && $invoice->subscription->status === 'pending') {
            $plan = $invoice->subscription->plan;

            // Smart Renewal Logic: extend current expiry if active (Fix #1)
            $existingActive = \App\Models\Subscription::where('restaurant_id', $invoice->restaurant_id)
                ->whereIn('status', ['active', 'hold'])
                ->where('id', '!=', $invoice->subscription_id)
                ->latest('expires_at') // Get the one furthest in the future
                ->first();

            $startDate = now();
            if ($existingActive && $existingActive->expires_at && $existingActive->expires_at->isFuture()) {
                $startDate = $existingActive->expires_at;
            }

            $endDate = $startDate->copy()->addDays($plan->duration_days ?? 30);

            // Approval Guard (Fix #2): If restaurant is manually suspended, new sub starts on 'hold'
            $status = ($invoice->restaurant && $invoice->restaurant->admin_note) ? 'hold' : 'active';

            $invoice->subscription->update([
                'status' => $status,
                'starts_at' => $startDate,
                'expires_at' => $endDate,
                'expiry_warning_sent' => false,
                'expiry_grace_notified' => false,
                'final_notice_sent' => false,
            ]);

            // Side effect: If we activated a sub and no admin note, ensure restaurant is active
            if ($status === 'active' && $invoice->restaurant) {
                // Check profile completeness too for safety
                $completeness = $invoice->restaurant->getProfileCompleteness();
                if ($completeness['is_complete']) {
                    $invoice->restaurant->update(['is_active' => true]);
                }
            }
        }

        // Release B: an invoice approved by hand counts as paid too.
        if ($invoice->credits) {
            app(\App\Services\CreditService::class)->change((int) $invoice->restaurant_id, (int) $invoice->credits, 'topup', [
                'invoice_id' => $invoice->id,
                'admin_id'   => auth()->id(),
                'note'       => 'Bought ' . (int) $invoice->credits . ' credits (' . $invoice->invoice_number . '), approved by Venyo',
            ]);
        } elseif ($invoice->subscription_id && $invoice->restaurant_id) {
            // The free campaign credits, once, with the restaurant's first paid subscription.
            app(\App\Services\CreditService::class)->grantFreeCredits((int) $invoice->restaurant_id);
        }

        // Activate the promotion if attached
        if ($invoice->promotion && in_array($invoice->promotion->status, ['pending', 'pending_payment'])) {
            // Determine status based on start date
            $promotion = $invoice->promotion;
            if ($promotion->start_date->toDateString() <= now()->toDateString()) {
                $promotion->update(['status' => 'active']);
            } else {
                $promotion->update(['status' => 'pending']);
            }
        }

        $invoice->load('subscription.plan', 'restaurant', 'promotion');
        return $this->success($invoice, 'Invoice approved and service activated');
    }

    /**
     * Reject pending invoice.
     */
    public function reject(int $id): JsonResponse
    {
        $invoice = Invoice::with(['subscription', 'promotion'])->findOrFail($id);

        if ($invoice->status !== 'unpaid' && $invoice->status !== 'pending') {
            return $this->error('Only unpaid or pending invoices can be rejected', 422);
        }

        $invoice->update(['status' => 'rejected']);

        Log::channel('billing')->warning('INVOICE_REJECTED', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'amount' => $invoice->amount,
            'restaurant_id' => $invoice->restaurant_id,
            'admin_id' => auth()->id(),
            'type' => $invoice->subscription_id ? 'subscription' : 'promotion',
        ]);

        if ($invoice->subscription) {
            $invoice->subscription->update(['status' => 'canceled']);
        }

        if ($invoice->promotion) {
            $invoice->promotion->update(['status' => 'rejected']);
        }

        return $this->success($invoice, 'Invoice rejected successfully');
    }

    /**
     * Void a paid/pending invoice.
     */
    public function void(int $id): JsonResponse
    {
        $invoice = Invoice::findOrFail($id);

        if ($invoice->status === 'void') {
            return $this->error('Invoice is already void', 422);
        }

        $invoice->update(['status' => 'voided']);

        Log::channel('billing')->warning('INVOICE_VOIDED', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'amount' => $invoice->amount,
            'restaurant_id' => $invoice->restaurant_id,
            'admin_id' => auth()->id(),
        ]);

        if ($invoice->subscription) {
            $invoice->subscription->update(['status' => 'canceled']);

            // Re-verify restaurant status after cancellation (Fix #4)
            $restaurant = $invoice->restaurant;
            if ($restaurant && $restaurant->subscriptions()->where('status', 'active')->count() === 0) {
                $restaurant->update(['is_active' => false]);
            }
        }

        if ($invoice->promotion) {
            $invoice->promotion->update(['status' => 'canceled']);
        }

        return $this->success($invoice, 'Invoice voided successfully');
    }
}
