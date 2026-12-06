<?php

namespace App\Services;

use App\Models\Order;

class OrderNotificationService
{

    private const PAYMENT_METHOD_LABELS = [
        'online' => 'Оплата онлайн',
        'on_site' => 'Оплата на місці',
        'card' => 'Оплата карткою',
    ];

    public function __construct(
        private TelegramService $telegram,
    ){}

    public function notifyNewOrder(Order $order): void
    {
        $messageId = $this->telegram->sendMessage($this->buildMessage($order));

        if($messageId) {
            $order->update(['telegram_message_id' => $messageId]);
        }
    }

    public function notifyUpdatedOrder(Order $order): void
    {
        $text = $this->buildMessage($order);

        if($order->telegram_message_id) {
            $this->telegram->updateMessage($text, $order->telegram_message_id);

            return;
        }

        $this->notifyNewOrder($order);
    }

    public function buildMessage(Order $order): string
    {
       return "🌸 <b>Нове замовлення</b>\n\n"
            . '🧾 Замовлення: #' . e($order->order_number) . "\n\n"
            . $this->deliveryLines($order)
            . $this->customerLines($order)
            . $this->recipientLines($order)
            . "<b>Товари:</b>\n{$this->itemLines($order)}\n\n"
            . ($order->card_fee > 0 ? "🎴 Листівка: +{$order->card_fee} ₴\n" : '')
            . ($order->card_message ? '💌 Текст листівки: ' . e($order->card_message) . "\n" : '')
            . ($order->comment ? '📝 Коментар: ' . e($order->comment) . "\n" : '')
            . ($order->delivery_fee > 0 ? "🚚 Доставка: +{$order->delivery_fee} ₴\n" : '')
            . ($order->discount_amount > 0 ? "🏷 Знижка: -{$order->discount_amount} ₴\n" : '')
            . "💰 Сума: <b>{$order->total_amount} ₴</b>\n"
            . '💳 ' . $this->paymentMethodLabel($order) . "\n"
            . ($this->isPaid($order) ? "✅ Оплачено\n" : "❌ Не оплачено\n");
    }

    public function isPaid(Order $order): bool
    {
        return filled($order->payment_reference);
    }
    public function paymentMethodLabel(Order $order): string
    {
        return self::PAYMENT_METHOD_LABELS[$order->payment_method] ?? $order->payment_method;

    }
    public function itemLines(Order $order): string
    {
        return $order->items
            ->map(function ($item) {
                $line = '• ' . e($item->product->getTranslation('name', 'uk'));

                $options = array_filter([
                    $item->size?->getTranslation('name', 'uk'),
                    $item->color?->getTranslation('name', 'uk'),
                ]);

                if ($options) {
                    $line .= ' (' . e(implode(', ', $options)) . ')';
                }

                return $line . " × {$item->quantity}" . " * {$item->price_at_purchase}";
            })
            ->implode("\n");
    }
    /**
     * Who placed and pays for the order — the person the shop talks to about
     * it. Labelled, so nobody mistakes this number for the recipient's.
     */
    public function customerLines(Order $order): string
    {
        return "👤 <b>Замовник</b> (питання щодо замовлення — сюди)\n"
            . e($order->customer_name) . "\n"
            . '📞 ' . e($order->customer_phone) . "\n"
            . '✉️ ' . e($order->customer_email) . "\n\n";
    }

    /**
     * Who the bouquet goes to. A bouquet for someone else is often a surprise:
     * the recipient is called only to hand it over.
     */
    public function recipientLines(Order $order): string
    {
        if ($order->delivery_method !== 'delivery') {
            return '';
        }

        if ($order->for_self === true) {
            return "🎁 <b>Отримувач:</b> сам замовник\n\n";
        }

        if ($order->for_self === false) {
            return "🎁 <b>Отримувач — інша людина</b> (дзвонити лише курʼєру, щоб передати букет)\n"
                . e($order->recipient_name) . "\n"
                . '📞 ' . e($order->recipient_phone) . "\n\n";
        }

        // Placed before the storefront asked who the bouquet is for.
        return $order->recipient_name
            ? '🎁 <b>Отримувач:</b> ' . e($order->recipient_name) . "\n\n"
            : '';
    }

    public function deliveryLines(Order $order): string
    {
        if($order->delivery_method !== 'delivery'){
            return "🏃 <b>Самовивіз</b>\n\n";
        }

       return "🚚 <b>Доставка</b>\n"
            . "📅 Дата: <b>{$order->delivery_date->format('d.m.Y')}</b>\n"
            . '📍 ' . e($order->delivery_address) . "\n"
            . ($order->district ? '🏘 Район: ' . e($order->district->getTranslation('name', 'uk')) . "\n" : '')
            . "\n";
    }
}
