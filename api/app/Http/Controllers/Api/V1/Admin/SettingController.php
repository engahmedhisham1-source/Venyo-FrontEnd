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

        $validator = Validator::make($request->all(), [
            'preorder_deposit_percent' => ['required', 'numeric', 'min:' . $commission, 'max:100'],
            'commission_percent'       => ['nullable', 'numeric', 'min:0', 'max:50'],
            'crm_batch_size'           => ['nullable', 'integer', 'min:1', 'max:500'],
            'crm_consent_mode'         => ['nullable', 'in:unless_unsubscribed,only_after_yes'],
        ], [
            'preorder_deposit_percent.min' => 'The deposit cannot be lower than the ' . $commission . '% Venyo commission.',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $changes = [];

        $oldDeposit = Setting::depositPercent();
        $newDeposit = round((float) $request->input('preorder_deposit_percent'), 2);
        Setting::setValue(Setting::PREORDER_DEPOSIT_PERCENT, $newDeposit);
        if ($oldDeposit != $newDeposit) {
            $changes[] = "Pre-order deposit changed from {$oldDeposit}% to {$newDeposit}%";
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

        return $this->index();
    }
}
