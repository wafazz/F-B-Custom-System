<?php

namespace App\Filament\Resources;

use App\Filament\Occ;
use App\Filament\Resources\TaskTemplateResource\Pages;
use App\Models\Occ\TaskTemplate;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TaskTemplateResource extends Resource
{
    protected static ?string $model = TaskTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationGroup = 'Staff operations';

    protected static ?string $navigationLabel = 'Task templates';

    protected static ?string $modelLabel = 'task template';

    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        return Occ::isHqAdmin();
    }

    public static function canCreate(): bool
    {
        return Occ::isHqAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return Occ::isHqAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        return Occ::isHqAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return Occ::isHqAdmin();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(100),
            Forms\Components\Textarea::make('instruction')->maxLength(2000),
            ...Occ::scheduleFields(),
            Forms\Components\TimePicker::make('due_time')->seconds(false)->required(),
            Forms\Components\Select::make('assignee_user_id')->label('Assign to person')
                ->options(fn () => User::role(User::STAFF_ROLES)->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->requiredWithout('assignee_role')
                ->helperText('Choose a person, a role, or both.'),
            Forms\Components\Select::make('assignee_role')->label('Assign to role')
                ->options(['barista' => 'Barista', 'cashier' => 'Cashier', 'branch_manager' => 'Branch manager'])
                ->requiredWithout('assignee_user_id'),
            Forms\Components\Toggle::make('needs_photos')->label('Before and after photos required')->default(true),
            Forms\Components\Toggle::make('needs_approval')->label('Admin approval required'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name')->searchable()->wrap(),
            Tables\Columns\TextColumn::make('frequency'),
            Tables\Columns\TextColumn::make('due_time')->label('Due'),
            Tables\Columns\TextColumn::make('assignee.name')->label('Person')->placeholder('-'),
            Tables\Columns\TextColumn::make('assignee_role')->label('Role')->placeholder('-'),
            Tables\Columns\TextColumn::make('branch.name')->placeholder('All branches'),
            Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
        ])->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTaskTemplates::route('/'),
            'create' => Pages\CreateTaskTemplate::route('/create'),
            'edit' => Pages\EditTaskTemplate::route('/{record}/edit'),
        ];
    }
}
