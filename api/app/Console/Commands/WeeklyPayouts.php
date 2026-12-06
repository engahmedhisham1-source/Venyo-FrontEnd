<?php

namespace App\Console\Commands;

use App\Models\PayoutBatch;
use App\Services\WeeklyPayoutService;
use Illuminate\Console\Command;

/**
 * Release C: runs every minute. On payout day it closes the week at the cutoff (12:00 PM Cairo)
 * and sends the lines at the send time (1:00 PM). Both steps are safe to repeat.
 *
 *   php artisan payouts:weekly            normal run (the scheduler calls this)
 *   php artisan payouts:weekly --preview  show what the next cutoff would pay, change nothing
 */
class WeeklyPayouts extends Command
{
    protected $signature = 'payouts:weekly {--preview : show the lines of the next cutoff without saving anything}';

    protected $description = 'Close the weekly restaurant payouts at the cutoff and send them at the send time';

    public function handle(WeeklyPayoutService $service): int
    {
        if ($this->option('preview')) {
            $cutoff = $service->nextCutoff();
            $p = $service->preview($cutoff);
            $this->info('Next cutoff: ' . $cutoff->format('l j M Y, g:i A') . ' (Cairo). Total to send: ' . number_format($p['total'], 2) . ' EGP');
            foreach ($p['lines'] as $l) {
                $this->line("  {$l['restaurant']}: {$l['due']} EGP ({$l['orders']} orders)");
            }
            foreach ($p['held'] as $l) {
                $this->line("  ON HOLD {$l['restaurant']}: {$l['due']} EGP ({$l['reason']})");
            }
            return self::SUCCESS;
        }

        // 1) Close the most recent cutoff once. It also catches up if the server was down at the cutoff,
        //    but only on the same payout day (within 10 hours), so installing this release on another
        //    day never closes and sends an old week by surprise.
        $last = $service->lastCutoff();
        if (now()->diffInMinutes($last) < 600
            && !PayoutBatch::where('cutoff_at', $last->format('Y-m-d H:i:s'))->exists()) {
            $batch = $service->freeze($last);
            if ($batch) {
                $this->info("Batch {$batch->id} frozen: {$batch->restaurants_count} restaurants, {$batch->total} EGP");
            }
        }

        // 2) Send every closed batch whose send time has come (paused ones wait).
        $due = PayoutBatch::where('status', 'frozen')
            ->where('paused', false)
            ->where('send_at', '<=', now()->setTimezone(WeeklyPayoutService::TZ)->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->get();
        foreach ($due as $batch) {
            $service->send($batch);
            $this->info("Batch {$batch->id} sent");
        }

        return self::SUCCESS;
    }
}
