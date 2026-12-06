<?php

namespace App\Support;

use App\Models\Order;

class OrderWhatsAppMessage
{
    public function build(Order $order): string
    {
        $lines = [
            __('Order #:id', ['id' => $order->public_id]),
            __('Date: :date', ['date' => $order->created_at->format('Y-m-d H:i')]),
            __('Name: :name', ['name' => $order->customer_name]),
            __('Phone: :phone', ['phone' => $order->customer_phone]),
            __('Location: :location', ['location' => $order->customer_location]),
            '',
        ];

        foreach ($order->items as $item) {
            $code = $item->product_code ? __('Code: :code', ['code' => $item->product_code]).' · ' : '';
            $lines[] = $code.$item->product_name.' × '.$item->quantity.' — '.PriceFormatter::format($item->unit_price, $item->currency);
        }

        $lines[] = '';
        $lines[] = __('Total: :total', ['total' => PriceFormatter::format($order->total, $order->currency)]);

        return implode("\n", $lines);
    }
}
