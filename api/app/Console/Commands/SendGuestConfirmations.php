<?php

namespace App\Console\Commands;

use App\Mail\GuestConfirmationMail;
use App\Models\RestaurantGuest;
use App\Models\Setting;
use App\Services\CrmService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Release A (CRM): sends the free "Have you dined there?" e-mail to imported contacts,
 * a few at a time (the batch size is a setting), only between 9 AM and 6 PM Cairo time.
 * Runs every minute from the scheduler.
 */
class SendGuestConfirmations extends Command
{
    protected $signature = 'crm:send-confirmations {--force-window : ignore the 9 AM - 6 PM rule (testing only)}';

    protected $description = 'Send confirmation e-mails to imported contacts in small batches';

    public function handle(CrmService $crm): int
    {
        // Release B: no confirmation e-mail is sent unless Venyo switches it back on (admin setting).
        if (!$crm->confirmationEmailsOn()) {
            return self::SUCCESS;
        }

        $hour = (int) Carbon::now('Africa/Cairo')->format('G');
        if (!$this->option('force-window') && ($hour < 9 || $hour >= 18)) {
            return self::SUCCESS;
        }

        $batch = max(1, min(500, (int) Setting::getValue('crm_batch_size', 20)));

        $guests = RestaurantGuest::with('restaurant')
            ->where('import_status', 'pending')
            ->whereNotNull('email')
            ->whereNull('import_confirm_sent_at')
            ->whereHas('restaurant', fn($q) => $q->whereNull('crm_paused_at'))
            ->orderBy('id')
            ->limit($batch)
            ->get();

        foreach ($guests as $guest) {
            // Claim the row first so two overlapping runs can never send twice.
            $claimed = RestaurantGuest::where('id', $guest->id)
                ->whereNull('import_confirm_sent_at')
                ->update(['import_confirm_sent_at' => now()]);
            if (!$claimed) {
                continue;
            }

            try {
                Mail::to($guest->email)->send(new GuestConfirmationMail($guest));
            } catch (\Throwable $e) {
                Log::error('CRM confirmation e-mail failed', ['guest_id' => $guest->id, 'error' => $e->getMessage()]);
                $guest->update(['import_status' => 'bounced']);
                $crm->flag($guest->fresh());
            }
        }

        if ($guests->count()) {
            $this->info('Processed ' . $guests->count() . ' confirmation e-mails.');
        }

        return self::SUCCESS;
    }
}
