<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SellerResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\Seller;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class SellerResource extends Resource
{
    protected static ?string $model = Seller::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $navigationGroup = 'Parts Marketplace';
    protected static ?string $navigationLabel = 'Sellers & Partner Shops';
    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function canView(Model $record): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Seller::where('seller_type', Seller::TYPE_PARTNER_SHOP)
            ->where('verification_status', Seller::VERIFICATION_PENDING)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Shop & Seller Profile')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('user_id')
                        ->label('Account Owner')
                        ->relationship('user', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\Select::make('seller_type')
                        ->label('Seller Type')
                        ->options([
                            Seller::TYPE_PARTNER_SHOP => 'Partner Motor Shop',
                            Seller::TYPE_PERSONAL => 'Personal Rider Seller',
                        ])
                        ->default(Seller::TYPE_PARTNER_SHOP)
                        ->required(),
                    Forms\Components\TextInput::make('shop_name')
                        ->required()
                        ->maxLength(150),
                    Forms\Components\TextInput::make('contact_number')
                        ->required()
                        ->maxLength(30),
                    Forms\Components\TextInput::make('business_permit_no')
                        ->maxLength(80),
                    Forms\Components\TextInput::make('address')
                        ->required()
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('description')
                        ->rows(2)
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('latitude')->numeric(),
                    Forms\Components\TextInput::make('longitude')->numeric(),
                    Forms\Components\Toggle::make('has_delivery')->label('Offers Delivery'),
                    Forms\Components\Toggle::make('is_24_7')->label('Open 24/7'),
                ]),

            Forms\Components\Section::make('Partner Monetization')
                ->columns(3)
                ->schema([
                    Forms\Components\TextInput::make('commission_rate')
                        ->label('Platform Fee (%)')
                        ->numeric()
                        ->suffix('%')
                        ->default(5.00)
                        ->minValue(0)
                        ->maxValue(50)
                        ->required(),
                    Forms\Components\Toggle::make('is_featured')
                        ->label('Featured Partner'),
                    Forms\Components\DateTimePicker::make('featured_until')
                        ->label('Featured Until')
                        ->nullable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('shop_name')
                    ->label('Shop / Seller')
                    ->description(fn (Seller $record): string => $record->user?->email ?? '')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('seller_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        Seller::TYPE_PERSONAL => 'Personal Rider',
                        default => 'Partner Shop',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        Seller::TYPE_PERSONAL => 'gray',
                        default => 'info',
                    }),
                Tables\Columns\TextColumn::make('verification_status')
                    ->label('Review Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst($state ?? 'none'))
                    ->color(fn (?string $state): string => match ($state) {
                        Seller::VERIFICATION_APPROVED => 'success',
                        Seller::VERIFICATION_PENDING => 'warning',
                        Seller::VERIFICATION_REJECTED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('business_permit_no')
                    ->label('Permit #')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('address')
                    ->limit(28)
                    ->searchable(),
                Tables\Columns\TextColumn::make('parts_count')
                    ->counts('parts')
                    ->label('Listings')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_official_store')
                    ->label('Official')
                    ->boolean(),
                Tables\Columns\IconColumn::make('is_featured')
                    ->label('Featured')
                    ->boolean(),
                Tables\Columns\TextColumn::make('commission_rate')
                    ->label('Fee')
                    ->suffix('%')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('seller_type')
                    ->label('Seller Type')
                    ->options([
                        Seller::TYPE_PARTNER_SHOP => 'Partner Shops',
                        Seller::TYPE_PERSONAL => 'Personal Rider Sellers',
                    ]),
                Tables\Filters\SelectFilter::make('verification_status')
                    ->label('Review Status')
                    ->options([
                        Seller::VERIFICATION_PENDING => 'Pending Review',
                        Seller::VERIFICATION_APPROVED => 'Approved',
                        Seller::VERIFICATION_REJECTED => 'Rejected',
                        Seller::VERIFICATION_NONE => 'None (Personal)',
                    ]),
                Tables\Filters\TernaryFilter::make('is_featured')->label('Featured'),
            ])
            ->actions([
                Tables\Actions\Action::make('approve_partner')
                    ->label('Approve Shop')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (Seller $record): bool => $record->isPartnerShop()
                        && $record->verification_status !== Seller::VERIFICATION_APPROVED)
                    ->requiresConfirmation()
                    ->modalHeading('Approve Partner Motor Shop?')
                    ->modalDescription('Grants Official Partner Store status, unlimited catalog listings, and formal reservation checkout.')
                    ->action(function (Seller $record): void {
                        $before = $record->only([
                            'is_verified',
                            'is_official_store',
                            'verification_status',
                            'rejection_reason',
                        ]);

                        $record->forceFill([
                            'is_verified' => true,
                            'is_official_store' => true,
                            'verification_status' => Seller::VERIFICATION_APPROVED,
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                            'rejection_reason' => null,
                        ])->save();

                        AdminAuditLog::record(
                            action: 'seller.partner_approved',
                            target: $record,
                            before: $before,
                            after: $record->only([
                                'is_verified',
                                'is_official_store',
                                'verification_status',
                                'rejection_reason',
                            ]),
                            notes: "Approved partner motor shop {$record->shop_name}."
                        );

                        Notification::make()
                            ->title("{$record->shop_name} Approved")
                            ->body('Partner shop is now live as an Official Store.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject_partner')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Seller $record): bool => $record->isPartnerShop()
                        && $record->verification_status === Seller::VERIFICATION_PENDING)
                    ->form([
                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('Reason shown to applicant')
                            ->required()
                            ->minLength(8)
                            ->placeholder('e.g., Business permit number could not be verified.'),
                    ])
                    ->action(function (Seller $record, array $data): void {
                        $before = $record->only([
                            'is_verified',
                            'is_official_store',
                            'verification_status',
                            'rejection_reason',
                        ]);

                        $record->forceFill([
                            'is_verified' => false,
                            'is_official_store' => false,
                            'verification_status' => Seller::VERIFICATION_REJECTED,
                            'verified_by' => Auth::id(),
                            'verified_at' => null,
                            'rejection_reason' => $data['rejection_reason'],
                        ])->save();

                        AdminAuditLog::record(
                            action: 'seller.partner_rejected',
                            target: $record,
                            before: $before,
                            after: $record->only([
                                'is_verified',
                                'is_official_store',
                                'verification_status',
                                'rejection_reason',
                            ]),
                            notes: $data['rejection_reason']
                        );

                        Notification::make()
                            ->title("{$record->shop_name} Application Rejected")
                            ->warning()
                            ->send();
                    }),

                Tables\Actions\Action::make('toggle_official')
                    ->label(fn (Seller $record): string => $record->is_official_store ? 'Revoke Official' : 'Mark Official')
                    ->icon('heroicon-o-sparkles')
                    ->color('info')
                    ->visible(fn (Seller $record): bool => $record->isPartnerShop())
                    ->action(function (Seller $record): void {
                        $before = ['is_official_store' => (bool) $record->is_official_store];
                        $next = !$record->is_official_store;
                        $record->forceFill(['is_official_store' => $next])->save();

                        AdminAuditLog::record(
                            action: 'seller.official_status_updated',
                            target: $record,
                            before: $before,
                            after: ['is_official_store' => $next],
                            notes: "Official store flag updated for {$record->shop_name}."
                        );

                        Notification::make()->title('Official store badge updated')->success()->send();
                    }),

                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSellers::route('/'),
        ];
    }
}