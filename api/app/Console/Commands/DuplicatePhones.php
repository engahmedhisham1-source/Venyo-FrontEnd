<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Release C6: lists diner accounts that share one phone number (made before the rule
 * "one phone number, one account"). It changes nothing; Boss decides what to do with each.
 */
class DuplicatePhones extends Command
{
    protected $signature = 'users:duplicate-phones';
    protected $description = 'List diner accounts that share the same phone number';

    public function handle(): int
    {
        $groups = User::whereNotNull('phone_normalized')
            ->select('phone_normalized')
            ->groupBy('phone_normalized')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('phone_normalized');

        if ($groups->isEmpty()) {
            $this->info('No two accounts share a phone number.');
            return self::SUCCESS;
        }

        foreach ($groups as $phone) {
            $this->line('Phone ending ' . substr($phone, -4) . ':');
            User::where('phone_normalized', $phone)->orderBy('id')->get()->each(function (User $u) {
                $email = (string) $u->email;
                $at = strpos($email, '@');
                $masked = $at > 2 ? substr($email, 0, 2) . str_repeat('*', $at - 2) . substr($email, $at) : $email;
                $this->line(sprintf('  user #%d, %s, joined %s%s', $u->id, $masked, optional($u->created_at)->format('Y-m-d'), $u->is_active ? '' : ', deactivated'));
            });
        }
        $this->warn($groups->count() . ' phone number(s) are shared. Nothing was changed.');

        return self::SUCCESS;
    }
}
