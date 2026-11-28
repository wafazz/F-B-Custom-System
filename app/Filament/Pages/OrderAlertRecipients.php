<?php

namespace App\Filament\Pages;

use App\Services\Settings\SettingsRepository;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * @property Form $form
 */
class OrderAlertRecipients extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Order alert recipients';

    protected static ?int $navigationSort = 7;

    protected static string $view = 'filament.pages.order-alert-recipients';

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(SettingsRepository $settings): void
    {
        $rows = json_decode((string) $settings->get('onsend.alert_recipients', '[]'), true);

        $this->form->fill([
            'recipients' => is_array($rows) ? array_values($rows) : [],
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('WhatsApp recipients for order delay alerts')
                    ->description('Each number gets one WhatsApp when an open order is still not completed 10, 15 and 20 minutes after it was placed. Use country code with no "+", e.g. 60123456789.')
                    ->schema([
                        Repeater::make('recipients')
                            ->label('Receiver numbers')
                            ->schema([
                                TextInput::make('name')
                                    ->label('Name / role')
                                    ->placeholder('e.g. Branch manager KLCC')
                                    ->maxLength(60),
                                TextInput::make('phone')
                                    ->label('WhatsApp number')
                                    ->tel()
                                    ->required()
                                    ->placeholder('60123456789')
                                    ->regex('/^\+?[0-9\s\-]{8,20}$/')
                                    ->validationMessages([
                                        'regex' => 'Enter digits with country code, e.g. 60123456789.',
                                    ]),
                            ])
                            ->columns(2)
                            ->addActionLabel('Add number')
                            ->reorderable(false)
                            ->defaultItems(0)
                            ->collapsible(),
                    ]),
            ]);
    }

    public function save(SettingsRepository $settings): void
    {
        $state = $this->form->getState();

        // Normalise to digits only and drop duplicates, so one number never gets two alerts.
        $seen = [];
        $rows = [];
        foreach ((array) ($state['recipients'] ?? []) as $row) {
            $digits = preg_replace('/\D+/', '', (string) ($row['phone'] ?? '')) ?? '';
            if ($digits === '' || isset($seen[$digits])) {
                continue;
            }
            $seen[$digits] = true;
            $rows[] = [
                'phone' => $digits,
                'name' => trim((string) ($row['name'] ?? '')),
            ];
        }

        $json = json_encode($rows, JSON_UNESCAPED_UNICODE);

        $settings->set('onsend.alert_recipients', $json);
        config(['services.onsend.alert_recipients' => $rows]);

        Notification::make()
            ->title('Order alert recipients saved')
            ->body(count($rows).' number(s) will receive order delay alerts.')
            ->success()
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
