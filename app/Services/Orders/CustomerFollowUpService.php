<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\PosGuest;
use App\Services\Messaging\OnSendClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends the customer a WhatsApp follow-up once a paid order is about an hour old.
 * Each order is attempted at most once, and only orders paid within the last 3 hours
 * are considered, so enabling the feature never blasts customers with old orders.
 */
class CustomerFollowUpService
{
    /** Minutes after payment before the follow-up goes out. */
    public const DELAY_MINUTES = 60;

    /** Orders paid longer ago than this are ignored (prevents backfill). */
    public const LOOKBACK_HOURS = 3;

    /** Used when no custom follow-up template is saved. */
    public const DEFAULT_TEMPLATE = 'Hi {customer}, thank you for your order *{order_number}* at {branch}! '
        ."We hope you're enjoying your drinks. We'd love to see you again soon ☕";

    /**
     * Sent to walk-in guests who did NOT consent to marketing. Transactional only:
     * no offers, no invitation to return, and a way to stop messages.
     */
    public const NEUTRAL_TEMPLATE = 'Hi {customer}, thanks for your order *{order_number}* at {branch}. '
        .'To stop receiving these messages, ask any Star Coffee cashier.';

    public function __construct(
        protected OnSendClient $client,
    ) {}

    /** @return array{sent: int, failed: int, skipped: bool} */
    public function run(): array
    {
        $summary = ['sent' => 0, 'failed' => 0, 'skipped' => false];

        if (! config('services.onsend.enabled') || ! config('services.onsend.followup_enabled')) {
            $summary['skipped'] = true;

            return $summary;
        }

        $orders = Order::query()
            ->where('payment_status', PaymentStatus::Paid->value)
            ->whereNotNull('paid_at')
            ->where('paid_at', '<=', now()->subMinutes(self::DELAY_MINUTES))
            ->where('paid_at', '>=', now()->subHours(self::LOOKBACK_HOURS))
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value])
            ->with([
                'branch:id,name,code',
                'user:id,name,phone',
                'posGuest:id,nickname,phone,marketing_consent,messages_opted_out_at',
            ])
            ->get();

        foreach ($orders as $order) {
            // The unique order_id index makes a repeat run (or overlapping scheduler) a no-op.
            if (! $this->claim($order->id)) {
                continue;
            }

            // Walk-in guest (no registered account): use the guest's own phone and consent.
            $guest = $order->user_id === null ? $order->posGuest : null;

            if ($guest !== null && $guest->messages_opted_out_at !== null) {
                $this->record($order->id, null, null, 'Skipped: guest asked to stop messages.');

                continue;
            }

            $recipient = $guest !== null ? $this->guestRecipient($guest) : $this->recipientFor($order);
            if ($recipient === null) {
                $this->record($order->id, null, null, 'No valid customer phone number (country code first, digits only).');

                continue;
            }

            $result = $this->client->sendText($recipient, $this->buildMessage($order, $guest));

            $this->record(
                $order->id,
                $recipient,
                $result['ok'] ? ($result['message_id'] ?? null) : null,
                $result['ok'] ? null : mb_substr((string) ($result['error'] ?? 'Unknown error'), 0, 250),
            );

            if ($result['ok']) {
                $summary['sent']++;
            } else {
                $summary['failed']++;
                Log::warning('[customer-followup] send failed', [
                    'order_id' => $order->id,
                    'error' => $result['error'] ?? null,
                ]);
            }

            $gap = (int) config('services.onsend.send_delay_seconds', 5);
            if ($gap > 0) {
                sleep(min(10, max(3, $gap)));
            }
        }

        return $summary;
    }

    protected function claim(int $orderId): bool
    {
        return DB::table('customer_followups')->insertOrIgnore([
            'order_id' => $orderId,
            'attempted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    protected function record(int $orderId, ?string $recipient, ?string $messageId, ?string $error): void
    {
        DB::table('customer_followups')->where('order_id', $orderId)->update([
            'recipient' => $recipient,
            'message_id' => $messageId,
            'error' => $error,
            'updated_at' => now(),
        ]);
    }

    /**
     * Strips everything except digits (no symbols, spaces or "+"), then turns a
     * local leading 0 into Malaysia's country code 60 (e.g. 012-345 6789 → 60123456789).
     */
    protected function recipientFor(Order $order): ?string
    {
        $snapshot = $order->customer_snapshot ?? [];
        $raw = (string) ($snapshot['phone'] ?? $order->user?->phone ?? '');

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '60'.substr($digits, 1);
        }

        if (strlen($digits) < 8) {
            return null;
        }

        return $digits;
    }

    /** Same digit rules as recipientFor(); the guest phone is stored as +60… so the + is dropped here. */
    protected function guestRecipient(PosGuest $guest): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $guest->phone) ?? '';

        return strlen($digits) < 8 ? null : $digits;
    }

    protected function buildMessage(Order $order, ?PosGuest $guest = null): string
    {
        $snapshot = $order->customer_snapshot ?? [];
        $name = trim((string) ($snapshot['name'] ?? $order->user?->name ?? $guest?->nickname ?? ''));

        $branch = $order->branch;
        $branchLabel = $branch?->name ?? 'Star Coffee';

        // Guests without marketing consent only get the transactional message (editable in HQ settings).
        if ($guest !== null && ! $guest->marketing_consent) {
            $template = trim((string) config('services.onsend.followup_neutral_template', ''));
            if ($template === '') {
                $template = self::NEUTRAL_TEMPLATE;
            }
        } else {
            $template = trim((string) config('services.onsend.followup_template', ''));
            if ($template === '') {
                $template = self::DEFAULT_TEMPLATE;
            }
        }

        return strtr($template, [
            '{customer}' => $name !== '' ? $name : 'there',
            '{order_number}' => (string) $order->number,
            '{branch}' => $branchLabel,
        ]);
    }
}
