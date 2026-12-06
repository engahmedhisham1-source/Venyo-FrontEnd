<?php

namespace App\Notifications;

use App\Models\Restaurant;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Release 3 (H11): the daily / weekly report sent to the restaurant owner at the
 * restaurant's closing time. Email + live pop-up + dashboard notification list.
 */
class OwnerPeriodReport extends Notification
{
    use Queueable, BuildsReservationEmail;

    /**
     * @param array<string,int> $stats  all numbers of the period
     * @param array<int,string> $examples up to 5 short lines of open reservations
     */
    public function __construct(
        protected Restaurant $restaurant,
        protected string $period,
        protected string $title,
        protected array $stats,
        protected int $openCount,
        protected array $examples = []
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'broadcast', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title . ' - ' . ($this->restaurant->name_en ?: $this->restaurant->name_ar))
            ->view('emails.owner-period-report', [
                'title' => $this->title,
                'weekly' => $this->period === 'weekly',
                'stats' => $this->stats,
                'openCount' => $this->openCount,
                'examples' => $this->examples,
                'boardUrl' => $this->ownerReservationsUrl() . ($this->openCount > 0 ? '?status=accepted' : ''),
            ]);
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->data());
    }

    public function toArray(object $notifiable): array
    {
        return $this->data();
    }

    protected function data(): array
    {
        $s = $this->stats;
        $message = "{$this->title}: {$s['total']} " . ($s['total'] === 1 ? 'reservation' : 'reservations') . ", {$s['guests']} " . ($s['guests'] === 1 ? 'guest' : 'guests') . ", {$s['completed']} completed, "
            . "{$s['no_show']} no-show, {$s['canceled']} canceled.";
        if ($this->openCount > 0) {
            $message .= " {$this->openCount} accepted " . ($this->openCount > 1 ? 'reservations are' : 'reservation is')
                . " still open - please close " . ($this->openCount > 1 ? 'them' : 'it') . '.';
        }

        return [
            'type' => 'report.ready',
            'period' => $this->period,
            'report_title' => $this->title,
            'open_count' => $this->openCount,
            'stats' => $this->stats,
            'message' => $message,
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return 'report.ready';
    }
}
