<?php

namespace App\Notifications\Concerns;

use App\Models\Order;

/**
 * Shared formatting for pre-order emails, so the customer receipt and the
 * restaurant's copy always show the same numbers.
 */
trait BuildsOrderEmail
{
    /**
     * Line items ready for the email table.
     */
    protected function orderItems(Order $order): array
    {
        return $order->items->map(fn($item) => [
            'name'     => ($item->menuItem?->name_en ?: $item->menuItem?->name_ar) ?: 'Item',
            'quantity' => (int) $item->quantity,
            'total'    => number_format((float) $item->price * (int) $item->quantity, 2),
        ])->all();
    }

    protected function money($value): string
    {
        return number_format((float) $value, 2);
    }

    /**
     * The percentage actually charged on THIS order. The deposit setting is
     * adjustable, so an older order may not match today's value.
     */
    protected function depositPercent(Order $order): int
    {
        $total = (float) $order->total;

        return $total > 0 ? (int) round((float) $order->online_amount / $total * 100) : 0;
    }

    /**
     * Customer-facing payment breakdown rows.
     */
    protected function paymentRows(Order $order): array
    {
        $percent = $this->depositPercent($order);

        return array_filter([
            'Order number'   => $order->order_number,
            'Order total'    => $this->money($order->total) . ' EGP',
            "Paid online ({$percent}%)" => $this->money($order->online_amount) . ' EGP',
            'Pay at the restaurant (' . (100 - $percent) . '%)' => $this->money($order->remaining_amount) . ' EGP',
        ], fn($v) => $v !== null && $v !== '');
    }
}
