<?php

namespace App\Console\Commands;

use App\Services\Orders\CustomerFollowUpService;
use Illuminate\Console\Command;

class SendCustomerFollowUps extends Command
{
    protected $signature = 'orders:customer-followups';

    protected $description = 'Send a WhatsApp follow-up to customers about 1 hour after their paid order';

    public function handle(CustomerFollowUpService $followups): int
    {
        $result = $followups->run();

        $this->info(now()->toDateTimeString().' — orders:customer-followups '
            .($result['skipped'] ? 'skipped (OnSend or customer follow-up disabled)' : "sent {$result['sent']}, failed {$result['failed']}"));

        return self::SUCCESS;
    }
}
