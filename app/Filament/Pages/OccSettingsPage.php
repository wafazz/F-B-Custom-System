<?php

namespace App\Filament\Pages;

use App\Filament\Occ;
use App\Services\Occ\OccSettings;
use App\Services\Settings\SettingsRepository;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;

/**
 * @property Form $form
 */
class OccSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Staff operations';

    protected static ?string $navigationLabel = 'Times and alerts';

    protected static ?string $title = 'Times and alerts';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'operations-settings';

    protected static string $view = 'filament.pages.occ-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(OccSettings $occ): void
    {
        $this->form->fill([
            'opening_deadline' => $occ->openingDeadline(),
            'closing_start' => $occ->closingStart(),
            'closing_end' => $occ->closingEnd(),
            'reminder_minutes' => $occ->reminderMinutes(),
            'receivers' => $occ->receivers(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Section::make('Checklist times')
                ->description('Changes apply to checklists created from now on. A closing end earlier than the start means the next morning.')
                ->schema([
                    TimePicker::make('opening_deadline')->seconds(false)->required(),
                    TimePicker::make('closing_start')->label('Closing window opens')->seconds(false)->required(),
                    TimePicker::make('closing_end')->label('Closing window ends')->seconds(false)->required(),
                    TextInput::make('reminder_minutes')->label('Remind this many minutes before')->numeric()->minValue(5)->maxValue(240)->required(),
                ])->columns(2),
            Section::make('Who else is told when a checklist is not completed')
                ->description('Users with the Owner role are always told (from their profile phone number).')
                ->schema([
                    Repeater::make('receivers')->label('Extra WhatsApp numbers')->schema([
                        TextInput::make('name')->maxLength(60),
                        TextInput::make('phone')->label('WhatsApp number')->tel()->required()->regex('/^\+?[0-9\s\-]{8,20}$/'),
                    ])->columns(2)->defaultItems(0)->addActionLabel('Add number'),
                ]),
        ]);
    }

    public function save(SettingsRepository $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();

        foreach (['opening_deadline', 'closing_start', 'closing_end'] as $key) {
            $settings->set("occ.{$key}", Carbon::parse($state[$key])->format('H:i'));
        }
        $settings->set('occ.reminder_minutes', (string) (int) $state['reminder_minutes']);
        $settings->set('occ.receivers', json_encode(array_values($state['receivers'] ?? []), JSON_UNESCAPED_UNICODE));

        Notification::make()->title('Saved')->success()->send();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function canAccess(): bool
    {
        return Occ::isHqAdmin();
    }
}
