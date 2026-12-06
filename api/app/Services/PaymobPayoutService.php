<?php

namespace App\Services;

use App\Models\Restaurant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;

/**
 * Paymob Payouts (Disbursement) integration.
 *
 * Sends the restaurant's share (60% of the order total) to the restaurant's
 * registered payout account after an order is completed. Venyo keeps its commission (see Setting::COMMISSION_PERCENT).
 *
 * API reference: https://payouts.paymobsolutions.com/docs/
 *   - Token:        POST  {base}/o/token/        (OAuth2 password grant, form-urlencoded)
 *   - Disburse:     POST  {base}/disburse/       (JSON, Bearer)
 *   - Budget:       GET   {base}/budget/inquire/ (Bearer)
 *   - Inquire:      GET   {base}/transaction/inquire/ (Bearer, JSON body)
 */
class PaymobPayoutService
{
    private string $env;
    private string $baseUrl;
    private array $creds;

    /** Wallet-type issuers only need an msisdn (+ national_id). */
    public const WALLET_ISSUERS = ['vodafone', 'etisalat', 'orange', 'bank_wallet'];
    /** Bank-type issuers need full_name + account/IBAN + bank_code (+ national_id). */
    public const BANK_ISSUERS = ['bank_card', 'instant_bank'];

    /**
     * Bank codes accepted by Paymob Payouts for bank_card / instant_bank issuers.
     * Sending anything outside this set returns HTTP 400 ("bank_code not valid").
     */
    public const VALID_BANK_CODES = [
        'AUB', 'MIDB', 'BDC', 'HSBC', 'CAE', 'EGB', 'UB', 'QNB', 'ARAB', 'ENBD',
        'ABK', 'NBK', 'ABC', 'FAB', 'ADIB', 'CIB', 'HDB', 'MISR', 'AAIB', 'EALB',
        'EDBE', 'FAIB', 'BLOM', 'ADCB', 'BOA', 'SAIB', 'NBE', 'ABRK', 'POST', 'NSB',
        'IDB', 'SCB', 'MASH', 'AIB', 'GASC', 'ARIB', 'PDAC', 'NBG', 'CBE', 'BBE',
    ];

    /** Paymob rejects disbursements below this amount (EGP). */
    public const MIN_DISBURSE_AMOUNT = 5.0;

    public function __construct()
    {
        $this->env = config('payout.environment', 'staging');
        $this->baseUrl = rtrim(config("payout.base_urls.{$this->env}"), '/');
        $this->creds = config("payout.{$this->env}");
    }

    public function isEnabled(): bool
    {
        return (bool) config('payout.enabled', false);
    }

    public function environment(): string
    {
        return $this->env;
    }

    /**
     * Get a valid access token (cached ~55 min). Re-authenticates if missing.
     */
    public function authenticate(bool $forceRefresh = false): string
    {
        $cacheKey = "paymob_payout_token_{$this->env}";

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if ($cached) {
                return $cached;
            }
        }

        $response = Http::asForm()->timeout(config('payout.timeout', 30))
            ->post("{$this->baseUrl}/o/token/", [
                'client_id' => $this->creds['client_id'],
                'client_secret' => $this->creds['client_secret'],
                'username' => $this->creds['username'],
                'password' => $this->creds['password'],
                'grant_type' => 'password',
            ]);

        if (!$response->successful() || !$response->json('access_token')) {
            Log::channel('billing')->error('Paymob Payout Auth Failed', [
                'env' => $this->env,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to authenticate with Paymob Payouts');
        }

        $token = $response->json('access_token');
        // Tokens expire in 3600s; cache a bit less to be safe.
        Cache::put($cacheKey, $token, now()->addMinutes(55));

        return $token;
    }

    /**
     * Inquire the current available balance (budget).
     * @return array{raw:string, balance:float|null}
     */
    public function budgetInquire(): array
    {
        $token = $this->authenticate();
        $response = Http::withToken($token)
            ->timeout(config('payout.timeout', 30))
            ->get("{$this->baseUrl}/budget/inquire/");

        if ($response->status() === 401) {
            $token = $this->authenticate(true);
            $response = Http::withToken($token)->timeout(config('payout.timeout', 30))
                ->get("{$this->baseUrl}/budget/inquire/");
        }

        return [
            'raw' => $response->body(),
            'balance' => $response->json('current_balance'),
        ];
    }

    /**
     * Build the disburse payload for a restaurant's payout account.
     *
     * @throws Exception if the restaurant has an incomplete payout account.
     */
    public function buildPayload(Restaurant $restaurant, float $amount, string $clientReferenceId): array
    {
        $issuer = $restaurant->payout_issuer;

        if (!$issuer) {
            throw new Exception('Restaurant has no payout account configured.');
        }

        $payload = [
            'issuer' => $issuer,
            'amount' => round($amount, 2),
            'national_id' => $restaurant->payout_national_id,
            'client_reference_id' => $clientReferenceId,
            'customer_bears_fees' => (bool) config('payout.customer_bears_fees', false),
        ];

        if (in_array($issuer, self::WALLET_ISSUERS, true)) {
            if (empty($restaurant->payout_msisdn)) {
                throw new Exception('Wallet payout requires an msisdn (phone number).');
            }
            $payload['msisdn'] = $restaurant->payout_msisdn;
        } elseif (in_array($issuer, self::BANK_ISSUERS, true)) {
            if (empty($restaurant->payout_full_name) || empty($restaurant->payout_bank_account_number) || empty($restaurant->payout_bank_code)) {
                throw new Exception('Bank payout requires full name, account/IBAN and bank code.');
            }
            if (!in_array($restaurant->payout_bank_code, self::VALID_BANK_CODES, true)) {
                throw new Exception("Invalid Paymob bank code '{$restaurant->payout_bank_code}'. Must be one of: " . implode(', ', self::VALID_BANK_CODES) . '.');
            }
            $payload['full_name'] = $restaurant->payout_full_name;
            $payload['bank_card_number'] = $restaurant->payout_bank_account_number;
            $payload['bank_code'] = $restaurant->payout_bank_code;
            if ($issuer === 'bank_card') {
                $payload['bank_transaction_type'] = 'cash_transfer';
            }
        } else {
            throw new Exception("Unsupported payout issuer: {$issuer}");
        }

        return $payload;
    }

    /**
     * Execute a disbursement.
     * @return array Paymob response (transaction_id, disbursement_status, ...)
     * @throws Exception on transport failure.
     */
    public function disburse(array $payload): array
    {
        $token = $this->authenticate();

        $response = Http::withToken($token)
            ->timeout(config('payout.timeout', 30))
            ->post("{$this->baseUrl}/disburse/", $payload);

        if ($response->status() === 401) {
            $token = $this->authenticate(true);
            $response = Http::withToken($token)->timeout(config('payout.timeout', 30))
                ->post("{$this->baseUrl}/disburse/", $payload);
        }

        if (!$response->successful()) {
            Log::channel('billing')->error('Paymob Disburse HTTP Failed', [
                'env' => $this->env,
                'status' => $response->status(),
                'body' => $response->body(),
                'reference' => $payload['client_reference_id'] ?? null,
            ]);
            throw new Exception('Disbursement request failed: ' . $response->body());
        }

        return $response->json() ?? [];
    }

    /**
     * Inquire the status of one or more transactions.
     */
    public function transactionInquire(array $referenceIds, bool $bankTransactions = false): array
    {
        $token = $this->authenticate();
        $response = Http::withToken($token)
            ->timeout(config('payout.timeout', 30))
            ->send('GET', "{$this->baseUrl}/transaction/inquire/", [
                'json' => [
                    'transactions_ids_list' => $referenceIds,
                    'bank_transactions' => $bankTransactions,
                ],
            ]);

        return $response->json() ?? ['raw' => $response->body()];
    }

    /**
     * Generate a unique client reference id for an order payout.
     *
     * Paymob Payouts requires this field to be a bare, valid UUID
     * ("client_reference_id: Must be a valid UUID."), so we cannot prefix it.
     * Order traceability is preserved via the Payout row's order_id column.
     */
    public static function referenceFor(int $orderId): string
    {
        return Str::uuid()->toString();
    }
}
