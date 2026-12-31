<?php

namespace App\Services\Occ;

use App\Models\User;
use App\Services\Messaging\OnSendClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/** WhatsApp notices. A failed send is logged and never breaks the action that caused it. */
class OccNotifier
{
    public function __construct(private OnSendClient $onsend, private OccSettings $settings) {}

    /** @param  iterable<User>  $users */
    public function users(iterable $users, string $message): void
    {
        $phones = [];
        foreach ($users as $user) {
            $phones[] = (string) $user->phone;
        }
        $this->phones($phones, $message);
    }

    /** Owners and HQ admins. */
    public function admins(string $message): void
    {
        $this->users(User::role(['owner', 'hq_admin'])->get(), $message);
    }

    /** "Checklist not completed": the owner, plus any extra receivers set in settings. */
    public function missedChecklist(string $message): void
    {
        $this->phones([
            ...User::role('owner')->pluck('phone')->all(),
            ...array_column($this->settings->receivers(), 'phone'),
        ], $message);
    }

    /** @param  array<int, string|null>  $phones */
    private function phones(array $phones, string $message): void
    {
        $unique = [];
        foreach ($phones as $phone) {
            $digits = preg_replace('/\D+/', '', (string) $phone);
            // Local numbers (01x...) need the Malaysian country code.
            if (str_starts_with($digits, '0')) {
                $digits = '6'.$digits;
            }
            if ($digits !== '') {
                $unique[$digits] = true;
            }
        }

        if ($unique === [] || ! $this->onsend->isConfigured()) {
            return;
        }

        $send = function () use ($unique, $message): void {
            foreach (array_keys($unique) as $phone) {
                try {
                    $result = $this->onsend->sendText((string) $phone, $message);
                    if (! $result['ok']) {
                        Log::warning('OCC WhatsApp notice failed', ['error' => $result['error'] ?? null]);
                    }
                } catch (Throwable $e) {
                    Log::warning('OCC WhatsApp notice failed', ['error' => $e->getMessage()]);
                }
            }
        };

        // In a web request, send after the response so staff are not kept waiting.
        app()->runningInConsole() ? $send() : dispatch($send)->afterResponse();
    }
}
