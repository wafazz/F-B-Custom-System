<?php

namespace App\Filament\Pages;

use App\Services\Messaging\OnSendClient;
use App\Services\Orders\CustomerFollowUpService;
use App\Services\Settings\SettingsRepository;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * @property Form $form
 */
class OnSendSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'WhatsApp (OnSend)';

    protected static ?int $navigationSort = 6;

    protected static string $view = 'filament.pages.onsend-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public string $testPhone = '';

    public function mount(SettingsRepository $settings): void
    {
        $this->form->fill([
            'enabled' => $settings->get('onsend.enabled', config('services.onsend.enabled') ? '1' : '0') === '1',
            'api_token' => $settings->get('onsend.api_token', (string) config('services.onsend.api_token')),
            'send_delay_seconds' => (int) $settings->get('onsend.send_delay_seconds', (string) config('services.onsend.send_delay_seconds')),
            'followup_enabled' => $settings->get('onsend.followup_enabled', config('services.onsend.followup_enabled') ? '1' : '0') === '1',
            'followup_template' => $settings->get('onsend.followup_template', (string) config('services.onsend.followup_template')),
            'followup_neutral_template' => $settings->get('onsend.followup_neutral_template', (string) config('services.onsend.followup_neutral_template')) ?: CustomerFollowUpService::NEUTRAL_TEMPLATE,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('Connection')
                    ->description('OnSend (onsend.io) is an unofficial WhatsApp gateway. Find your API token in the OnSend dashboard after pairing your WhatsApp number.')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Enable WhatsApp fallback')
                            ->helperText('Kill-switch. When off, no WhatsApp messages are sent, even if the token is set.')
                            ->default(false),
                        TextInput::make('api_token')
                            ->label('API token')
                            ->password()
                            ->revealable()
                            ->helperText('Stored encrypted in the settings table. Visible only to HQ admins on this page.')
                            ->required(),
                    ]),

                Section::make('Anti-ban pacing')
                    ->description('Minimum delay between consecutive WhatsApp sends. OnSend recommends 3–10 seconds to reduce the risk of the number being flagged.')
                    ->schema([
                        TextInput::make('send_delay_seconds')
                            ->label('Delay between sends (seconds)')
                            ->numeric()
                            ->integer()
                            ->minValue(3)
                            ->maxValue(10)
                            ->default(5)
                            ->required(),
                    ]),

                Section::make('Order delay alerts')
                    ->description('Order delay WhatsApp alerts go to the recipients listed on the "Order alert recipients" page. They use the enable toggle above.'),

                Section::make('Customer follow-up')
                    ->description('Sends the customer a WhatsApp message about 1 hour after their order is paid. Only orders paid in the last 3 hours are messaged, and each order is messaged once. Uses the enable toggle above.')
                    ->schema([
                        Toggle::make('followup_enabled')
                            ->label('Send follow-up to customers')
                            ->helperText('Off by default. Turn on only after you have checked the message below.')
                            ->default(false),
                        Textarea::make('followup_template')
                            ->label('Message')
                            ->rows(4)
                            ->maxLength(1000)
                            ->helperText('Placeholders: {customer}, {order_number}, {branch}. Leave empty to use the default message.')
                            ->default(CustomerFollowUpService::DEFAULT_TEMPLATE),
                        Textarea::make('followup_neutral_template')
                            ->label('Message for guests who did not tick marketing consent')
                            ->rows(3)
                            ->maxLength(1000)
                            ->helperText('Sent to walk-in guests who did not tick marketing consent. Keep it transactional: no offers or invitations to return. Placeholders: {customer}, {order_number}, {branch}. Leave empty to use the built-in message.')
                            ->default(CustomerFollowUpService::NEUTRAL_TEMPLATE),
                    ]),
            ]);
    }

    public function save(SettingsRepository $settings): void
    {
        $data = $this->form->getState();

        $enabled = (bool) ($data['enabled'] ?? false);
        $delay = (int) ($data['send_delay_seconds'] ?? 5);

        $followupEnabled = (bool) ($data['followup_enabled'] ?? false);
        $followupTemplate = trim((string) ($data['followup_template'] ?? ''));
        $followupNeutralTemplate = trim((string) ($data['followup_neutral_template'] ?? ''));

        $settings->setMany([
            'onsend.enabled' => ['value' => $enabled ? '1' : '0'],
            'onsend.api_token' => ['value' => $data['api_token'] ?? null, 'encrypted' => true],
            'onsend.send_delay_seconds' => ['value' => (string) $delay],
            'onsend.followup_enabled' => ['value' => $followupEnabled ? '1' : '0'],
            'onsend.followup_template' => ['value' => $followupTemplate],
            'onsend.followup_neutral_template' => ['value' => $followupNeutralTemplate],
        ]);

        config([
            'services.onsend.enabled' => $enabled,
            'services.onsend.api_token' => $data['api_token'] ?? null,
            'services.onsend.send_delay_seconds' => $delay,
            'services.onsend.followup_enabled' => $followupEnabled,
            'services.onsend.followup_template' => $followupTemplate,
            'services.onsend.followup_neutral_template' => $followupNeutralTemplate,
        ]);

        Notification::make()
            ->title('OnSend settings saved')
            ->body($enabled
                ? 'WhatsApp fallback is enabled.'
                : 'WhatsApp fallback is disabled. No messages will be sent.')
            ->success()
            ->send();
    }

    /**
     * Sends a test WhatsApp message using the SAVED settings (not unsaved form input).
     */
    public function sendTest(OnSendClient $client): void
    {
        if (! config('services.onsend.enabled')) {
            Notification::make()
                ->title('WhatsApp fallback is disabled')
                ->body('Turn on "Enable WhatsApp fallback" and save before sending a test.')
                ->warning()
                ->send();

            return;
        }

        // Digits only, country code first, no leading "+" or "0" (e.g. 60123456789).
        $phone = preg_replace('/\D+/', '', $this->testPhone) ?? '';

        if ($phone === '' || strlen($phone) < 8 || str_starts_with($phone, '0')) {
            Notification::make()
                ->title('Enter a valid phone number')
                ->body('Use the country code and digits only, e.g. 60123456789.')
                ->danger()
                ->send();

            return;
        }

        $message = 'Hello from Star Coffee 👋 This is a test message from your admin panel. If you can read this, OnSend is connected.';

        $result = $client->sendText($phone, $message);

        if ($result['ok']) {
            Notification::make()
                ->title('Test message sent')
                ->body('Delivered to '.$phone.'.'
                    .(! empty($result['message_id']) ? ' Message ID: '.$result['message_id'] : ''))
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('OnSend rejected the request'.(isset($result['status']) ? ' (HTTP '.$result['status'].')' : ''))
            ->body($result['error'] ?? 'Unknown error. Check the OnSend dashboard for device status.')
            ->danger()
            ->persistent()
            ->send();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->hasRole(['super_admin', 'hq_admin']) ?? false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole(['super_admin', 'hq_admin']) ?? false;
    }
}
