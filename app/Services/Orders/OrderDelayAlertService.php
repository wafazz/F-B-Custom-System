<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Messaging\OnSendClient;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends a WhatsApp reminder to the configured alert number when an open order
 * is still not completed 10, 15 and 20 minutes after it was placed.
 * Each (order, threshold) pair is attempted at most once.
 */
class OrderDelayAlertService
{
    /** @var list<int> */
    public const THRESHOLDS = [10, 15, 20];

    /** Used when no custom template is saved for a threshold. */
    public const DEFAULT_TEMPLATE = "⏰ *Order delay alert — {threshold} min*\n\n"
        ."Order No: *{order_number}*\n"
        ."Branch: {branch}\n"
        ."Customer: {customer}\n"
        ."Order type: {order_type}\n"
        ."Status: {status}\n"
        ."Placed: {placed_at}\n"
        ."Not completed after: {waited_minutes} min";

    public function __construct(
        protected OnSendClient $client,
        protected SettingsRepository $settings,
    ) {}

    /** @return array{sent: int, failed: int, skipped: bool} */
    public function run(): array
    {
        $summary = ['sent' => 0, 'failed' => 0, 'skipped' => false];

        // Nothing to do while the kill-switch is off or no recipient is set.
        $recipients = $this->recipients();
        if (! config('services.onsend.enabled') || $recipients === []) {
            $summary['skipped'] = true;

            return $summary;
        }

        // Only orders placed in the last 2 hours. Without this window, open orders left
        // over from before the feature shipped would all receive alerts at once.
        $orders = Order::query()
            ->whereIn('status', [
                OrderStatus::Pending->value,
                OrderStatus::Preparing->value,
                OrderStatus::Ready->value,
            ])
            ->where('created_at', '<=', now()->subMinutes(min(self::THRESHOLDS)))
            ->where('created_at', '>=', now()->subHours(2))
            ->with(['branch:id,name,code', 'user:id,name,phone'])
            ->get();

        foreach ($orders as $order) {
            $waitedMinutes = (int) $order->created_at->diffInMinutes(now());

            foreach (self::THRESHOLDS as $threshold) {
                if ($waitedMinutes < $threshold) {
                    continue;
                }
                foreach ($recipients as $recipient) {
                    if (! $this->claim($order->id, $threshold, $recipient)) {
                        continue; // already attempted for this recipient
                    }

                    $result = $this->client->sendText(
                        $recipient,
                        $this->buildMessage($order, $threshold, $waitedMinutes),
                    );

                    DB::table('order_delay_alerts')
                        ->where('order_id', $order->id)
                        ->where('threshold_minutes', $threshold)
                        ->where('recipient', $recipient)
                        ->update([
                            'message_id' => $result['message_id'] ?? null,
                            'error' => $result['ok'] ? null : mb_substr((string) ($result['error'] ?? 'Unknown error'), 0, 250),
                            'updated_at' => now(),
                        ]);

                    if ($result['ok']) {
                        $summary['sent']++;
                    } else {
                        $summary['failed']++;
                        Log::warning('[order-delay-alert] send failed', [
                            'order_id' => $order->id,
                            'threshold' => $threshold,
                            'error' => $result['error'] ?? null,
                        ]);
                    }

                    // Pace sends to the same gateway to reduce ban risk (OnSend recommends 3–10s).
                    $gap = (int) config('services.onsend.send_delay_seconds', 5);
                    if ($gap > 0) {
                        sleep(min(10, max(3, $gap)));
                    }
                }
            }
        }

        return $summary;
    }

    /**
     * Insert the attempt row first; the unique index makes a second run a no-op.
     */
    protected function claim(int $orderId, int $threshold, string $recipient): bool
    {
        return DB::table('order_delay_alerts')->insertOrIgnore([
            'order_id' => $orderId,
            'threshold_minutes' => $threshold,
            'recipient' => $recipient,
            'attempted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    protected function buildMessage(Order $order, int $threshold, int $waitedMinutes): string
    {
        $snapshot = $order->customer_snapshot ?? [];
        $isWalkIn = ($snapshot['source'] ?? null) === 'walk-in';

        $customerName = $snapshot['name'] ?? $order->user?->name;
        $customerPhone = $snapshot['phone'] ?? $order->user?->phone;

        $customer = $isWalkIn
            ? 'Walk-in customer'
            : trim(($customerName ?: 'Guest').($customerPhone ? ' ('.$customerPhone.')' : ''));

        $branch = $order->branch;
        $branchLabel = $branch
            ? $branch->name.($branch->code ? ' ['.$branch->code.']' : '')
            : 'Unknown branch';

        $placed = $order->created_at->timezone(config('app.timezone'))->format('d M Y, h:i A');

        $templates = (array) config('services.onsend.alert_templates', []);
        $template = trim((string) ($templates[$threshold] ?? ''));
        if ($template === '') {
            $template = self::DEFAULT_TEMPLATE;
        }

        return strtr($template, [
            '{order_number}' => (string) $order->number,
            '{branch}' => $branchLabel,
            '{customer}' => $customer,
            '{order_type}' => $order->order_type?->label() ?? '-',
            '{status}' => $order->status?->label() ?? '-',
            '{placed_at}' => $placed,
            '{waited_minutes}' => (string) $waitedMinutes,
            '{threshold}' => (string) $threshold,
        ]);
    }

    /**
     * Normalised, de-duplicated recipient numbers from the alert recipients page.
     *
     * @return list<string>
     */
    protected function recipients(): array
    {
        $numbers = [];
        foreach ((array) config('services.onsend.alert_recipients', []) as $row) {
            $digits = preg_replace('/\D+/', '', (string) ($row['phone'] ?? '')) ?? '';
            if ($digits !== '') {
                $numbers[$digits] = true;
            }
        }

        return array_keys($numbers);
    }
}
