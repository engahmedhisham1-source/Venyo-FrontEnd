<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SettingController extends BaseController
{
    /**
     * Current platform settings, plus the values the admin UI needs
     * to explain what the deposit actually means.
     */
    public function index(): JsonResponse
    {
        return $this->success([
            'preorder_deposit_percent' => Setting::depositPercent(),
            // Release C2 (B162): the deposit per status (First-timer, Returning, Regular, VIP).
            'deposit_by_status'        => Setting::depositsByStatus(),
            'status_names'             => Setting::STATUS_NAMES,
            // Release C2 (B112): branch discounts, edited on the admin Plans page.
            'branch_discount_2_percent' => Setting::branchDiscountPercent(2),
            'branch_discount_3_percent' => Setting::branchDiscountPercent(3),
            // Release D1: Venyo Rewards numbers (B160, B169, B173)
            'rewards' => app(\App\Services\LoyaltyService::class)->numbers(),
            'commission_percent'       => Setting::commissionPercent(),
            'min_deposit_percent'      => Setting::minDepositPercent(),
            'free_period_enabled'      => (bool) config('preorder.free_period_enabled', false),
            // Release A (CRM)
            'crm_batch_size'           => (int) Setting::getValue(Setting::CRM_BATCH_SIZE, 20),
            'crm_consent_mode'         => Setting::getValue(Setting::CRM_CONSENT_MODE, 'unless_unsubscribed'),
        ], 'Settings retrieved successfully');
    }

    public function update(Request $request): JsonResponse
    {
        // The deposit can never be lower than the commission that will apply after this save.
        $commission = $request->filled('commission_percent')
            ? (float) $request->input('commission_percent')
            : Setting::commissionPercent();

        // Release C2: one deposit per status. Any status left out of the request keeps its saved value.
        $rules = [
            'commission_percent'        => ['nullable', 'numeric', 'min:0', 'max:50'],
            'crm_batch_size'            => ['nullable', 'integer', 'min:1', 'max:500'],
            'crm_consent_mode'          => ['nullable', 'in:unless_unsubscribed,only_after_yes'],
            'branch_discount_2_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'branch_discount_3_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
        ];
        $messages = [];
        foreach (Setting::DEPOSIT_BY_STATUS as $status => [$key]) {
            $rules["deposit_by_status.$status"] = ['nullable', 'numeric', 'min:' . $commission, 'max:100'];
            $messages["deposit_by_status.$status.min"] = 'The ' . Setting::STATUS_NAMES[$status]
                . ' deposit cannot be lower than the ' . $commission . '% Venyo commission.';
        }
        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // A new commission must not be higher than a deposit that stays as it is.
        foreach (Setting::depositsByStatus() as $status => $current) {
            $after = $request->filled("deposit_by_status.$status")
                ? (float) $request->input("deposit_by_status.$status")
                : $current;
            if ($after < $commission) {
                return $this->error('The ' . Setting::STATUS_NAMES[$status] . " deposit ({$after}%) would be lower than the {$commission}% commission. Raise that deposit first.", 422);
            }
        }

        $changes = [];

        foreach (Setting::DEPOSIT_BY_STATUS as $status => [$key]) {
            if (!$request->filled("deposit_by_status.$status")) {
                continue;
            }
            $old = Setting::depositPercentFor($status);
            $new = round((float) $request->input("deposit_by_status.$status"), 2);
            Setting::setValue($key, $new);
            if ($old != $new) {
                $changes[] = Setting::STATUS_NAMES[$status] . " pre-order deposit changed from {$old}% to {$new}%";
            }
        }

        foreach ([2 => Setting::BRANCH_DISCOUNT_2, 3 => Setting::BRANCH_DISCOUNT_3] as $branch => $key) {
            $field = $branch === 2 ? 'branch_discount_2_percent' : 'branch_discount_3_percent';
            if (!$request->filled($field)) {
                continue;
            }
            $old = Setting::branchDiscountPercent($branch);
            $new = round((float) $request->input($field), 2);
            Setting::setValue($key, $new);
            if ($old != $new) {
                $changes[] = ($branch === 2 ? '2nd branch' : '3rd and later branches') . " discount changed from {$old}% to {$new}%";
            }
        }

        if ($request->filled('commission_percent')) {
            $oldCommission = Setting::commissionPercent();
            $newCommission = round((float) $request->input('commission_percent'), 2);
            Setting::setValue(Setting::COMMISSION_PERCENT_KEY, $newCommission);
            if ($oldCommission != $newCommission) {
                $changes[] = "Venyo commission changed from {$oldCommission}% to {$newCommission}%";
            }
        }

        // Release D1: Venyo Rewards numbers. Field => [setting key, lowest, highest, name].
        $rewardFields = [
            'points_per_booking' => ['points_per_booking', 0, 100000, 'Points per completed booking'],
            'points_per_preorder_booking' => ['points_per_preorder_booking', 0, 100000, 'Points per completed booking with a pre-order'],
            'egp_per_1000_points' => ['points_egp_per_1000', 0, 10000, 'EGP value of 1,000 points'],
            'explorer_voucher_egp' => ['explorer_voucher_egp', 0, 100000, 'Explorer voucher (EGP)'],
            'explorer_at' => ['badge_explorer_bookings', 1, 1000, 'Explorer badge at (completed bookings)'],
            'gold_at' => ['badge_gold_bookings', 1, 1000, 'Gold badge at (completed bookings)'],
            'platinum_at' => ['badge_platinum_bookings', 1, 1000, 'Platinum badge at (completed bookings)'],
        ];
        $incoming = (array) $request->input('rewards', []);
        if ($incoming) {
            $current = app(\App\Services\LoyaltyService::class)->numbers();
            $after = $current;
            foreach ($rewardFields as $field => [$key, $min, $max, $label]) {
                if (!array_key_exists($field, $incoming) || $incoming[$field] === '' || $incoming[$field] === null) {
                    continue;
                }
                if (!is_numeric($incoming[$field]) || $incoming[$field] < $min || $incoming[$field] > $max) {
                    return $this->error("{$label}: please enter a number from {$min} to {$max}.", 422);
                }
                // Release D2b (D1 test W5): points and badge levels are whole numbers.
                if ($field !== 'egp_per_1000_points' && $field !== 'explorer_voucher_egp' && floor((float) $incoming[$field]) != (float) $incoming[$field]) {
                    return $this->error("{$label}: please enter a whole number.", 422);
                }
                $after[$field] = (float) $incoming[$field];
            }
            if (!($after['explorer_at'] < $after['gold_at'] && $after['gold_at'] < $after['platinum_at'])) {
                return $this->error('The badges must go up: Explorer, then Gold, then Platinum.', 422);
            }
            foreach ($rewardFields as $field => [$key, $min, $max, $label]) {
                if ((float) $after[$field] != (float) $current[$field]) {
                    Setting::setValue($key, $after[$field] + 0);
                    $changes[] = "{$label} changed from {$current[$field]} to {$after[$field]}";
                }
            }
        }

        if ($request->filled('crm_batch_size')) {
            $old = (int) Setting::getValue(Setting::CRM_BATCH_SIZE, 20);
            $new = (int) $request->input('crm_batch_size');
            Setting::setValue(Setting::CRM_BATCH_SIZE, $new);
            if ($old !== $new) {
                $changes[] = "CRM e-mail batch size changed from {$old} to {$new}";
            }
        }

        if ($request->filled('crm_consent_mode')) {
            $old = Setting::getValue(Setting::CRM_CONSENT_MODE, 'unless_unsubscribed');
            $new = $request->input('crm_consent_mode');
            Setting::setValue(Setting::CRM_CONSENT_MODE, $new);
            if ($old !== $new) {
                $changes[] = "CRM consent mode changed from {$old} to {$new}";
            }
        }

        foreach ($changes as $line) {
            activity('settings')
                ->causedBy($request->user())
                ->log($line);
        }

        // Release C2b: say "saved" after a save (the data is the same as index()).
        return $this->success($this->index()->getData(true)['data'] ?? [], 'Settings saved successfully');
    }
}
