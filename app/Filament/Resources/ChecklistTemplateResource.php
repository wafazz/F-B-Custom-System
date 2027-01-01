<?php

namespace App\Filament\Resources;

use App\Filament\Occ;
use App\Filament\Resources\ChecklistTemplateResource\Pages;
use App\Models\Occ\ChecklistTemplate;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ChecklistTemplateResource extends Resource
{
    protected static ?string $model = ChecklistTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Staff operations';

    protected static ?string $navigationLabel = 'Checklist templates';

    protected static ?string $modelLabel = 'checklist template';

    protected static ?int $navigationSort = 4;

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
            Forms\Components\Select::make('type')->options(['opening' => 'Opening', 'closing' => 'Closing'])->required(),
            ...Occ::scheduleFields(),
            Forms\Components\Repeater::make('items')->relationship()->orderColumn('sort_order')
                ->schema([
                    Forms\Components\TextInput::make('label')->label('Item')->required()->maxLength(200),
                    Forms\Components\Toggle::make('photo_required')->label('Before and after photos required'),
                ])
                ->minItems(1)->required()->columnSpanFull()->addActionLabel('Add item'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name')->searchable()->wrap(),
            Tables\Columns\TextColumn::make('type')->badge(),
            Tables\Columns\TextColumn::make('frequency'),
            Tables\Columns\TextColumn::make('branch.name')->placeholder('All branches'),
            Tables\Columns\TextColumn::make('items_count')->counts('items')->label('Items'),
            Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
        ])->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChecklistTemplates::route('/'),
            'create' => Pages\CreateChecklistTemplate::route('/create'),
            'edit' => Pages\EditChecklistTemplate::route('/{record}/edit'),
        ];
    }
}
