<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MechanicResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\Mechanic;
use App\Services\MechanicWalletService;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Database\Eloquent\Model;



class MechanicResource extends Resource
{
    protected static ?string $model = Mechanic::class;
    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'Mechanic KYC & Roster';
    protected static ?int $navigationSort = 1;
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

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Applicant & Shop Details')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('name')->label('Mechanic Name'),
                    Infolists\Components\TextEntry::make('user.email')->label('Account Email'),
                    Infolists\Components\TextEntry::make('contact_number')->label('Phone'),
                    Infolists\Components\TextEntry::make('shop_name')->label('Shop Name'),
                    Infolists\Components\TextEntry::make('specialization'),
                    Infolists\Components\TextEntry::make('years_experience')->suffix(' yrs'),
                    Infolists\Components\TextEntry::make('diagnostic_fee_base')->money('PHP'),
                    Infolists\Components\TextEntry::make('gov_id_type')->label('ID Type')->badge(),
                    Infolists\Components\TextEntry::make('verification_status')
                        ->badge()
                        ->color(fn(string $state): string => match ($state) {
                            'approved' => 'success',
                            'pending' => 'warning',
                            'rejected' => 'danger',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('address')->columnSpanFull(),
                    Infolists\Components\TextEntry::make('rejection_reason')
                        ->visible(fn(Mechanic $record) => filled($record->rejection_reason))
                        ->color('danger')
                        ->columnSpanFull(),
                ]),

            Infolists\Components\Section::make('Private KYC Verification Documents')
                ->schema([
                    Infolists\Components\TextEntry::make('kyc_documents')
                        ->label('')
                        ->state(function (Mechanic $record): HtmlString {
                            $record->loadMissing('media');
                            if ($record->media->isEmpty()) {
                                return new HtmlString('<p class="text-sm text-gray-500">No documents uploaded.</p>');
                            }

                            $cards = $record->media->map(function ($media) {
                                $url = route('admin.private.media', $media);
                                $label = strtoupper(str_replace('_', ' ', $media->collection ?? 'Document'));
                                return <<<HTML
                                    <div style="border:1px solid #e5e7eb;border-radius:10px;padding:10px;background:#fafafa;">
                                        <div style="font-size:11px;font-weight:700;margin-bottom:6px;color:#374151;">{$label}</div>
                                        <a href="{$url}" target="_blank">
                                            <img src="{$url}" alt="{$label}" style="width:100%;max-height:220px;object-fit:contain;border-radius:6px;background:#111;" />
                                        </a>
                                    </div>
                                HTML;
                            })->implode('');

                            return new HtmlString("<div style=\"display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;\">{$cards}</div>");
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('shop_name')->searchable(),
                Tables\Columns\TextColumn::make('contact_number'),
                Tables\Columns\TextColumn::make('wallet.balance')
                    ->label('Wallet')
                    ->money('PHP')
                    ->default(0),
                Tables\Columns\TextColumn::make('verification_status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_available')->label('Online')->boolean(),
                Tables\Columns\TextColumn::make('created_at')->since()->label('Applied'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('verification_status')
                    ->options([
                        'pending' => 'Pending Review',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Inspect KYC'),

                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn(Mechanic $record) => $record->verification_status !== 'approved')
                    ->requiresConfirmation()
                    ->modalHeading('Approve Mechanic & Grant ₱200 Launch Bonus?')
                    ->action(function (Mechanic $record) {
                        $before = $record->only(['is_verified', 'verification_status']);

                        $record->update([
                            'is_verified' => true,
                            'verification_status' => 'approved',
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                            'rejection_reason' => null,
                        ]);

                        $bonusTx = app(MechanicWalletService::class)->grantStarterBonusIfEligible($record, Auth::id());

                        AdminAuditLog::record(
                            action: 'mechanic.approved',
                            target: $record,
                            before: $before,
                            after: $record->only(['is_verified', 'verification_status']),
                            notes: $bonusTx ? 'Approved with ₱200 starter credits.' : 'Approved (starter bonus previously granted).'
                        );

                        Notification::make()
                            ->title("Approved {$record->name}")
                            ->body($bonusTx ? '₱200.00 starter credits added to wallet.' : 'Mechanic Mode unlocked.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn(Mechanic $record) => $record->verification_status === 'pending')
                    ->form([
                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('Reason shown to applicant')
                            ->required()
                            ->minLength(8)
                            ->placeholder('e.g., Front ID photo is blurry. Please upload a clearer photo.'),
                    ])
                    ->action(function (Mechanic $record, array $data) {
                        $before = $record->only(['is_verified', 'verification_status', 'rejection_reason']);

                        $record->update([
                            'is_verified' => false,
                            'is_available' => false,
                            'verification_status' => 'rejected',
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                            'rejection_reason' => $data['rejection_reason'],
                        ]);

                        AdminAuditLog::record(
                            action: 'mechanic.rejected',
                            target: $record,
                            before: $before,
                            after: $record->only(['is_verified', 'verification_status', 'rejection_reason']),
                            notes: $data['rejection_reason']
                        );

                        Notification::make()->title('Application Rejected')->warning()->send();
                    }),

                Tables\Actions\Action::make('revoke')
                    ->label('Suspend')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn(Mechanic $record) => $record->verification_status === 'approved')
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Suspension Reason')
                            ->required()
                            ->minLength(8),
                    ])
                    ->action(function (Mechanic $record, array $data) {
                        $before = $record->only(['is_verified', 'is_available', 'verification_status']);

                        $record->update([
                            'is_verified' => false,
                            'is_available' => false,
                            'verification_status' => 'rejected',
                            'rejection_reason' => 'Suspended by Admin: ' . $data['reason'],
                        ]);

                        AdminAuditLog::record(
                            action: 'mechanic.suspended',
                            target: $record,
                            before: $before,
                            after: $record->only(['is_verified', 'is_available', 'verification_status']),
                            notes: $data['reason']
                        );

                        Notification::make()->title('Mechanic Suspended & Set Offline')->danger()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMechanics::route('/'),
        ];
    }
}