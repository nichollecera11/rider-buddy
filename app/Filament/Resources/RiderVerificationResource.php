<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RiderVerificationResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\User;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use App\Services\NotificationService;

class RiderVerificationResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $slug = 'rider-verifications';
    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'Rider ID Verification';
    protected static ?string $modelLabel = 'Rider Verification';
    protected static ?string $pluralModelLabel = 'Rider ID Verifications';
    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function canView(Model $record): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = User::where('rider_verification_status', 'pending')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where(function (Builder $query): void {
                $query->where('rider_verification_status', '!=', 'none')
                    ->orWhereNotNull('gov_id_front_path');
            });
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Rider Profile & Verification Status')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('name')->label('Full Name')->weight('bold'),
                    Infolists\Components\TextEntry::make('email')->label('Email'),
                    Infolists\Components\TextEntry::make('phone')->label('Mobile Number')->placeholder('Not set'),
                    Infolists\Components\TextEntry::make('gov_id_type')
                        ->label('Government ID Type')
                        ->formatStateUsing(fn(?string $state): string => $state ? strtoupper(str_replace('_', ' ', $state)) : '—')
                        ->badge(),
                    Infolists\Components\TextEntry::make('rider_verification_status')
                        ->label('KYC Status')
                        ->badge()
                        ->color(fn(?string $state): string => match ($state) {
                            'approved' => 'success',
                            'pending' => 'warning',
                            'rejected' => 'danger',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('rider_verified_at')
                        ->label('Verified At')
                        ->dateTime('M d, Y h:i A')
                        ->placeholder('Not verified yet'),
                    Infolists\Components\TextEntry::make('address')
                        ->label('Address / Barangay')
                        ->placeholder('Not set')
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('rider_rejection_reason')
                        ->label('Rejection / Revocation Reason')
                        ->visible(fn(User $record): bool => filled($record->rider_rejection_reason))
                        ->color('danger')
                        ->columnSpanFull(),
                ]),

            Infolists\Components\Section::make('Private Rider KYC Documents')
                ->schema([
                    Infolists\Components\TextEntry::make('rider_kyc_documents')
                        ->label('')
                        ->state(function (User $record): HtmlString {
                            $slots = [
                                'front' => ['label' => 'GOVERNMENT ID (FRONT)', 'path' => $record->gov_id_front_path],
                                'back' => ['label' => 'GOVERNMENT ID (BACK)', 'path' => $record->gov_id_back_path],
                                'selfie' => ['label' => 'SELFIE WITH ID', 'path' => $record->gov_id_selfie_path],
                            ];

                            $cards = collect($slots)
                                ->filter(fn(array $item): bool => filled($item['path']))
                                ->map(function (array $item, string $slot) use ($record): string {
                                    $url = route('admin.private.rider-id', ['user' => $record->id, 'slot' => $slot]);
                                    $label = e($item['label']);

                                    return <<<HTML
                                        <div style="border:1px solid #e5e7eb;border-radius:10px;padding:10px;background:#fafafa;">
                                            <div style="font-size:11px;font-weight:700;margin-bottom:6px;color:#374151;">{$label}</div>
                                            <a href="{$url}" target="_blank" rel="noopener">
                                                <img src="{$url}" alt="{$label}" style="width:100%;max-height:240px;object-fit:contain;border-radius:6px;background:#111;" />
                                            </a>
                                        </div>
                                    HTML;
                                })
                                ->implode('');

                            if ($cards === '') {
                                return new HtmlString('<p class="text-sm text-gray-500">No private ID photos uploaded.</p>');
                            }

                            return new HtmlString("<div style=\"display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;\">{$cards}</div>");
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('phone')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('gov_id_type')
                    ->label('ID Type')
                    ->formatStateUsing(fn(?string $state): string => $state ? strtoupper(str_replace('_', ' ', $state)) : '—')
                    ->badge(),
                Tables\Columns\TextColumn::make('rider_verification_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(?string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('rider_verified_at')
                    ->label('Verified')
                    ->since()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('rider_verification_status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Pending Review',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Inspect ID'),

                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn(User $record): bool => $record->rider_verification_status !== 'approved')
                    ->requiresConfirmation()
                    ->modalHeading('Approve Rider ID Verification?')
                    ->modalDescription('This marks the rider as verified and unlocks Rider Buy & Sell marketplace listings.')
                    ->action(function (User $record): void {
                        $before = $record->only(['rider_verification_status', 'rider_verified_at', 'rider_rejection_reason']);

                        $record->forceFill([
                            'rider_verification_status' => 'approved',
                            'rider_verified_by' => Auth::id(),
                            'rider_verified_at' => now(),
                            'rider_rejection_reason' => null,
                        ])->save();

                        AdminAuditLog::record(
                            action: 'rider.id_approved',
                            target: $record,
                            before: $before,
                            after: $record->only(['rider_verification_status', 'rider_verified_at', 'rider_rejection_reason']),
                            notes: 'Rider government ID approved from God Mode.'
                        );
                        // On Approve:
                        app(NotificationService::class)->notify(
                            userId: (int) $record->id,
                            category: 'kyc',
                            type: 'rider_kyc_approved',
                            title: 'Rider ID Verified',
                            body: 'Your account now carries the Verified Rider badge and marketplace posting access.',
                            actionRoute: '/(tabs)/profile',
                        );


                        Notification::make()
                            ->title("Approved {$record->name}")
                            ->body('Rider is now verified and can post marketplace listings.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn(User $record): bool => $record->rider_verification_status === 'pending')
                    ->form([
                        Forms\Components\Textarea::make('rider_rejection_reason')
                            ->label('Reason shown to rider')
                            ->required()
                            ->minLength(8)
                            ->placeholder('e.g., Selfie with ID is blurry or ID details are not readable.'),
                    ])
                    ->action(function (User $record, array $data): void {
                        $before = $record->only(['rider_verification_status', 'rider_verified_at', 'rider_rejection_reason']);

                        $record->forceFill([
                            'rider_verification_status' => 'rejected',
                            'rider_verified_by' => Auth::id(),
                            'rider_verified_at' => null,
                            'rider_rejection_reason' => $data['rider_rejection_reason'],
                        ])->save();

                        AdminAuditLog::record(
                            action: 'rider.id_rejected',
                            target: $record,
                            before: $before,
                            after: $record->only(['rider_verification_status', 'rider_verified_at', 'rider_rejection_reason']),
                            notes: $data['rider_rejection_reason']
                        );

                        // On Reject:
                        app(NotificationService::class)->notify(
                            userId: (int) $record->id,
                            category: 'kyc',
                            type: 'rider_kyc_rejected',
                            title: 'Rider ID Verification Declined',
                            body: 'Reason: ' . ($data['rider_verification_rejection_reason'] ?? 'Please resubmit a clearer ID photo.'),
                            actionRoute: '/(tabs)/profile',
                        );

                        Notification::make()
                            ->title('Rider ID Application Rejected')
                            ->warning()
                            ->send();
                    }),

                Tables\Actions\Action::make('revoke')
                    ->label('Revoke')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn(User $record): bool => $record->rider_verification_status === 'approved')
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Revocation Reason')
                            ->required()
                            ->minLength(8)
                            ->placeholder('e.g., Submitted ID failed secondary review.'),
                    ])
                    ->action(function (User $record, array $data): void {
                        $before = $record->only(['rider_verification_status', 'rider_verified_at', 'rider_rejection_reason']);

                        $record->forceFill([
                            'rider_verification_status' => 'rejected',
                            'rider_verified_by' => Auth::id(),
                            'rider_verified_at' => null,
                            'rider_rejection_reason' => 'Revoked by Admin: ' . $data['reason'],
                        ])->save();

                        AdminAuditLog::record(
                            action: 'rider.id_revoked',
                            target: $record,
                            before: $before,
                            after: $record->only(['rider_verification_status', 'rider_verified_at', 'rider_rejection_reason']),
                            notes: $data['reason']
                        );

                        // On Reject:
                        app(NotificationService::class)->notify(
                            userId: (int) $record->id,
                            category: 'kyc',
                            type: 'rider_kyc_rejected',
                            title: 'Rider ID Verification Declined',
                            body: 'Reason: ' . ($data['rider_verification_rejection_reason'] ?? 'Please resubmit a clearer ID photo.'),
                            actionRoute: '/(tabs)/profile',
                        );

                        Notification::make()
                            ->title("Verification Revoked for {$record->name}")
                            ->danger()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageRiderVerifications::route('/'),
        ];
    }
}