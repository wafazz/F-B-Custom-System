<?php

namespace App\Services\Occ;

use App\Services\Settings\SettingsRepository;

class OccSettings
{
    public function __construct(private SettingsRepository $settings) {}

    public function openingDeadline(): string
    {
        return $this->settings->get('occ.opening_deadline', '09:00');
    }

    public function closingStart(): string
    {
        return $this->settings->get('occ.closing_start', '22:00');
    }

    public function closingEnd(): string
    {
        return $this->settings->get('occ.closing_end', '23:59');
    }

    public function reminderMinutes(): int
    {
        return (int) $this->settings->get('occ.reminder_minutes', '30');
    }

    /** @return list<array{name: string, phone: string}> */
    public function receivers(): array
    {
        $rows = json_decode((string) $this->settings->get('occ.receivers', '[]'), true);

        return is_array($rows) ? array_values($rows) : [];
    }
}
