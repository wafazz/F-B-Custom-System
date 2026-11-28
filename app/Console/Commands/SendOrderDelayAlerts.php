<?php

namespace App\Console\Commands;

use App\Services\Orders\OrderDelayAlertService;
use Illuminate\Console\Command;

class SendOrderDelayAlerts extends Command
{
    protected $signature = 'orders:delay-alerts';

    protected $description = 'Send WhatsApp reminders for open orders not completed 10, 15 and 20 minutes after placement';

    public function handle(OrderDelayAlertService $alerts): int
    {
        $result = $alerts->run();

        $this->info(now()->toDateTimeString().' — orders:delay-alerts '
            .($result['skipped'] ? 'skipped (OnSend disabled or no alert number)' : "sent {$result['sent']}, failed {$result['failed']}"));

        return self::SUCCESS;
    }
}
