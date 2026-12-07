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
