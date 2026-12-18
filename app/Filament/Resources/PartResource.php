<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PartResource\Pages;
use App\Models\Brand;
use App\Models\Part;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class PartResource extends Resource
{
    protected static ?string $model = Part::class;
    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationGroup = 'Parts Marketplace';
    protected static ?string $navigationLabel = 'Parts Catalog';
    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function canView(Model $record): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Product Details')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('seller_id')
                        ->label('Partner Shop')
                        ->relationship('seller', 'shop_name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\Select::make('category_id')
                        ->relationship('category', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\Select::make('brand_id')
                        ->relationship('brand', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\TextInput::make('part_name')
                        ->required()
                        ->maxLength(180),
                    Forms\Components\TextInput::make('part_number')
                        ->label('SKU / Part Number')
                        ->maxLength(80),
                    Forms\Components\Select::make('type')
                        ->options([
                            'original' => 'Genuine / OEM (Original)',
                            'replacement' => 'OEM Replacement',
                            'aftermarket' => 'Aftermarket / Performance',
                        ])
                        ->default('aftermarket')
                        ->required(),
                    Forms\Components\Select::make('condition')
                        ->options([
                            'new' => 'Brand New',
                            'used' => 'Pre-Owned / Surplus',
                        ])
                        ->default('new')
                        ->required(),
                    Forms\Components\Select::make('status')
                        ->options([
                            'available' => 'Available',
                            'out_of_stock' => 'Out of Stock',
                            'hidden' => 'Hidden',
                        ])
                        ->default('available')
                        ->required(),
                    Forms\Components\TextInput::make('price')
                        ->numeric()
                        ->prefix('₱')
                        ->minValue(1)
                        ->required(),
                    Forms\Components\TextInput::make('stock_quantity')
                        ->numeric()
                        ->minValue(0)
                        ->default(10)
                        ->required(),
                    Forms\Components\FileUpload::make('main_image')
                        ->label('Product Photo')
                        ->disk('public')
                        ->directory('images/parts')
                        ->image()
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('description')
                        ->rows(3)
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Garage Bike Fitment ("Fits Your Garage Bike")')
                ->schema([
                    Forms\Components\Toggle::make('is_universal')
                        ->label('Universal Fit (fits all motorcycles)'),
                    Forms\Components\TextInput::make('oem_compatibility')
                        ->label('Fitment Summary (e.g. Honda Click 125i / 150i / 160)')
                        ->maxLength(255),
                    Forms\Components\Repeater::make('compatibilities')
                        ->relationship()
                        ->label('Structured Bike Compatibility Rules')
                        ->columns(4)
                        ->schema([
                            Forms\Components\Select::make('brand_id')
                                ->label('Brand')
                                ->options(fn () => Brand::orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->nullable(),
                            Forms\Components\TextInput::make('model_keyword')
                                ->label('Model Keyword')
                                ->placeholder('Click, NMAX, Mio...'),
                            Forms\Components\TextInput::make('engine_capacity_min')
                                ->label('Min CC')
                                ->numeric()
                                ->nullable(),
                            Forms\Components\TextInput::make('engine_capacity_max')
                                ->label('Max CC')
                                ->numeric()
                                ->nullable(),
                        ])
                        ->defaultItems(0)
                        ->addActionLabel('Add Compatible Bike Rule'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('main_image')
                    ->label('')
                    ->disk('public')
                    ->square(),
                Tables\Columns\TextColumn::make('part_name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->limit(36),
                Tables\Columns\TextColumn::make('seller.shop_name')
                    ->label('Partner Shop')
                    ->searchable(),
                Tables\Columns\TextColumn::make('category.name')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('price')
                    ->money('PHP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('stock_quantity')
                    ->label('Stock')
                    ->badge()
                    ->color(fn (int $state): string => $state > 3 ? 'success' : ($state > 0 ? 'warning' : 'danger'))
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_universal')
                    ->label('Universal')
                    ->boolean(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'available' => 'success',
                        'out_of_stock' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category_id')
                    ->label('Category')
                    ->relationship('category', 'name'),
                Tables\Filters\SelectFilter::make('seller_id')
                    ->label('Partner Shop')
                    ->relationship('seller', 'shop_name'),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'available' => 'Available',
                        'out_of_stock' => 'Out of Stock',
                        'hidden' => 'Hidden',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageParts::route('/'),
        ];
    }
    
}