<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\CreditLedger;
use App\Models\CreditPackage;
use App\Models\Invoice;
use App\Services\CreditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Release B: the restaurant's campaign credits. One credit sends one campaign e-mail.
 * Credits are bought in packages and paid through Paymob (the same pay-in account as
 * subscriptions and Featured).
 */
class CreditController extends BaseController
{
    public function __construct(protected CreditService $credits)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $history = CreditLedger::where('restaurant_id', $restaurant->id)->orderByDesc('id')->limit(30)->get()
            ->map(fn($l) => [
                'date'          => $l->created_at?->toIso8601String(),
                'change'        => (int) $l->delta,
                'balance_after' => (int) $l->balance_after,
                'reason'        => $l->reason,
                'note'          => $l->note,
            ]);

        return $this->success([
            'balance'      => $this->credits->balance($restaurant),
            'credit_price' => $this->credits->price(),
            'packages'     => CreditPackage::where('is_active', true)->orderBy('sort_order')->orderBy('credits')->get()
                ->map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'credits' => $p->credits, 'price' => $p->price]),
            'history'      => $history,
        ]);
    }

    /** Start a top-up: creates the invoice. The page then opens the Paymob payment for it. */
    public function topup(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $package = CreditPackage::where('is_active', true)->find((int) $request->input('package_id'));
        if (!$package) {
            return $this->error('Please choose a credit package.', 422);
        }

        // A top-up that was started but never paid is reused when it is the same package.
        $invoice = Invoice::where('restaurant_id', $restaurant->id)
            ->where('status', 'pending')
            ->where('credits', $package->credits)
            ->where('amount', $package->price)
            ->where('created_at', '>', now()->subDay())
            ->first();

        if (!$invoice) {
            $invoice = Invoice::create([
                'restaurant_id'  => $restaurant->id,
                'amount'         => $package->price,
                'status'         => 'pending',
                'invoice_number' => 'CRED-' . strtoupper(Str::random(8)),
                'credits'        => $package->credits,
            ]);
        }

        return $this->success([
            'invoice_id' => $invoice->id,
            'credits'    => (int) $invoice->credits,
            'amount'     => (float) $invoice->amount,
        ], 'Top-up created');
    }
}
