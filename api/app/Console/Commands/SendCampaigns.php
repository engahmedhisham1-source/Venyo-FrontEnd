<?php

namespace App\Console\Commands;

use App\Services\CampaignService;
use Illuminate\Console\Command;

/**
 * Release B: starts the campaigns whose send time has come and sends their e-mails in small
 * batches, only between 9 AM and 6 PM Cairo time. Runs every minute from the scheduler.
 */
class SendCampaigns extends Command
{
    protected $signature = 'campaigns:send {--force-window : ignore the 9 AM - 6 PM rule (testing only)}';

    protected $description = 'Start due campaigns and send campaign e-mails in small batches';

    public function handle(CampaignService $campaigns): int
    {
        $result = $campaigns->tick((bool) $this->option('force-window'));
        $this->info("Campaigns started: {$result['started']}, e-mails sent: {$result['sent']}");

        return self::SUCCESS;
    }
}
