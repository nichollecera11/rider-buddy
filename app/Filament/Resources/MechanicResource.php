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
use App\Services\NotificationService;


class MechanicResource extends Resource
{
    protected static ?string $model = Mechanic::class;
    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'Mechanic KYC & Roster';
    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }
    public static function canViewAny(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function canView(Model $record): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Applicant & Shop Details')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('name')->label('Mechanic Name'),
                    Infolists\Components\TextEntry::make('user.email')->label('Account Email'),
                    Infolists\Components\TextEntry::make('contact_number')->label('Primary Phone'),
                    Infolists\Components\TextEntry::make('emergency_contact')
                        ->label('Emergency Hotline')
                        ->placeholder('Not set'),
                    Infolists\Components\TextEntry::make('shop_name')->label('Shop Name'),
                    Infolists\Components\TextEntry::make('specialization')
                        ->placeholder('General Motorcycle Repair'),
                    Infolists\Components\TextEntry::make('years_experience')->suffix(' yrs'),
                    Infolists\Components\TextEntry::make('diagnostic_fee_base')
                        ->label('Diagnostic Fee')
                        ->money('PHP'),
                    Infolists\Components\TextEntry::make('service_fee_starts_at')
                        ->label('Service Starts At')
                        ->money('PHP')
                        ->placeholder('Not set'),
                    Infolists\Components\IconEntry::make('offers_vulcanizing')
                        ->label('Offers Vulcanizing')
                        ->boolean(),
                    Infolists\Components\IconEntry::make('offers_mobile_rescue')
                        ->label('Mobile Rescue')
                        ->boolean(),
                    Infolists\Components\IconEntry::make('is_24_7')
                        ->label('24/7 Emergency')
                        ->boolean(),
                    Infolists\Components\IconEntry::make('offers_towing')
                        ->label('Offers Towing')
                        ->boolean(),
                    Infolists\Components\TextEntry::make('phone_verified_at')
                        ->label('Phone OTP')
                        ->state(fn(Mechanic $record): string => $record->phone_verified_at
                            ? 'Verified (' . $record->phone_verified_at->format('M d, Y') . ')'
                            : 'Unverified')
                        ->badge()
                        ->color(fn(Mechanic $record): string => $record->phone_verified_at ? 'success' : 'danger'),
                    Infolists\Components\TextEntry::make('gov_id_type')->label('ID Type')->badge(),
                    Infolists\Components\TextEntry::make('verification_status')
                        ->badge()
                        ->color(fn(string $state): string => match ($state) {
                            'approved' => 'success',
                            'pending' => 'warning',
                            'suspended' => 'danger',
                            'rejected' => 'gray',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('address')->columnSpanFull(),
                    Infolists\Components\TextEntry::make('bio')
                        ->label('Shop Bio')
                        ->placeholder('No shop bio provided.')
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('rejection_reason')
                        ->visible(fn(Mechanic $record) => filled($record->rejection_reason))
                        ->color('danger')
                        ->columnSpanFull(),
                ]),

            Infolists\Components\Section::make('Service Wallet & Recent Ledger')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('wallet.balance')
                        ->label('Available Credits')
                        ->money('PHP')
                        ->default(0)
                        ->weight('bold'),
                    Infolists\Components\TextEntry::make('wallet.total_topups')
                        ->label('Total Top-Ups')
                        ->money('PHP')
                        ->default(0),
                    Infolists\Components\TextEntry::make('wallet.total_fees_deducted')
                        ->label('Fees Deducted')
                        ->money('PHP')
                        ->default(0),
                    Infolists\Components\IconEntry::make('wallet.is_frozen')
                        ->label('Wallet Frozen')
                        ->boolean()
                        ->trueColor('danger')
                        ->falseColor('success'),
                    Infolists\Components\TextEntry::make('recent_wallet_transactions')
                        ->label('Last 10 Credit Transactions')
                        ->columnSpanFull()
                        ->state(function (Mechanic $record): HtmlString {
                            $wallet = $record->wallet;
                            if (!$wallet) {
                                return new HtmlString('<p class="text-sm text-gray-500">No wallet initialized yet.</p>');
                            }

                            $txs = $wallet->transactions()->limit(10)->get();
                            if ($txs->isEmpty()) {
                                return new HtmlString('<p class="text-sm text-gray-500">No wallet transactions recorded yet.</p>');
                            }

                            $rows = $txs->map(function ($tx) {
                                $amt = (float) $tx->amount;
                                $sign = $amt >= 0 ? '+' : '-';
                                $color = $amt >= 0 ? '#15803d' : '#b91c1c';
                                $formattedAmt = $sign . '₱' . number_format(abs($amt), 2);
                                $balAfter = '₱' . number_format((float) $tx->balance_after, 2);
                                $type = e(strtoupper(str_replace('_', ' ', $tx->type)));
                                $notes = e($tx->notes ?? '—');
                                $date = e($tx->created_at?->format('M d, Y h:i A') ?? '');

                                return <<<HTML
                                    <tr style="border-bottom:1px solid #e5e7eb;">
                                        <td style="padding:6px 8px;font-size:11px;font-weight:700;">{$type}</td>
                                        <td style="padding:6px 8px;font-size:12px;font-weight:700;color:{$color};">{$formattedAmt}</td>
                                        <td style="padding:6px 8px;font-size:12px;">{$balAfter}</td>
                                        <td style="padding:6px 8px;font-size:12px;color:#374151;">{$notes}</td>
                                        <td style="padding:6px 8px;font-size:11px;color:#6b7280;white-space:nowrap;">{$date}</td>
                                    </tr>
                                HTML;
                            })->implode('');

                            return new HtmlString(<<<HTML
                                <div style="overflow-x:auto;border:1px solid #e5e7eb;border-radius:8px;">
                                    <table style="width:100%;border-collapse:collapse;text-align:left;">
                                        <thead style="background:#f9fafb;font-size:11px;color:#4b5563;">
                                            <tr>
                                                <th style="padding:6px 8px;">Type</th>
                                                <th style="padding:6px 8px;">Amount</th>
                                                <th style="padding:6px 8px;">Balance After</th>
                                                <th style="padding:6px 8px;">Notes</th>
                                                <th style="padding:6px 8px;">When</th>
                                            </tr>
                                        </thead>
                                        <tbody>{$rows}</tbody>
                                    </table>
                                </div>
                            HTML);
                        }),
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
                Tables\Columns\TextColumn::make('diagnostic_fee_base')
                    ->label('Diag Fee')
                    ->money('PHP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('wallet.balance')
                    ->label('Wallet')
                    ->money('PHP')
                    ->default(0)
                    ->color(fn(Mechanic $record): string => $record->wallet?->is_frozen ? 'danger' : 'success'),
                Tables\Columns\IconColumn::make('offers_vulcanizing')->label('Vulcanizing')->boolean(),
                Tables\Columns\IconColumn::make('offers_mobile_rescue')->label('Mobile')->boolean(),
                Tables\Columns\IconColumn::make('is_24_7')->label('24/7')->boolean(),
                Tables\Columns\IconColumn::make('offers_towing')->label('Towing')->boolean(),
                Tables\Columns\IconColumn::make('phone_verified_at')
                    ->label('OTP')
                    ->boolean()
                    ->state(fn(Mechanic $record): bool => filled($record->phone_verified_at)),
                Tables\Columns\TextColumn::make('verification_status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'suspended' => 'danger',
                        'rejected' => 'gray',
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
                        'suspended' => 'Suspended',
                    ]),
                Tables\Filters\TernaryFilter::make('offers_vulcanizing')->label('Offers Vulcanizing'),
                Tables\Filters\TernaryFilter::make('offers_mobile_rescue')->label('Mobile Rescue'),
                Tables\Filters\TernaryFilter::make('is_24_7')->label('24/7 Service'),
                Tables\Filters\TernaryFilter::make('offers_towing')->label('Offers Towing'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Inspect'),
                self::editShopAction(),
                self::walletControlAction(),
                self::approveAction(),
                self::rejectAction(),
                self::revokeAction(),
            ]);
    }

    private static function editShopAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('edit_shop')
            ->label('Edit Shop')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->fillForm(fn(Mechanic $record): array => [
                'shop_name' => $record->shop_name,
                'specialization' => $record->specialization,
                'address' => $record->address,
                'diagnostic_fee_base' => $record->diagnostic_fee_base,
                'service_fee_starts_at' => $record->service_fee_starts_at,
                'contact_number' => $record->contact_number,
                'emergency_contact' => $record->emergency_contact,
                'years_experience' => $record->years_experience,
                'bio' => $record->bio,
                'offers_vulcanizing' => (bool) $record->offers_vulcanizing,
                'offers_mobile_rescue' => (bool) $record->offers_mobile_rescue,
                'is_24_7' => (bool) $record->is_24_7,
                'offers_towing' => (bool) $record->offers_towing,
            ])
            ->form([
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('shop_name')
                        ->label('Shop Name')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('specialization')
                        ->label('Specialization')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('address')
                        ->label('Shop Address / Service Area')
                        ->required()
                        ->maxLength(500)
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('diagnostic_fee_base')
                        ->label('Diagnostic Fee (PHP)')
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                    Forms\Components\TextInput::make('service_fee_starts_at')
                        ->label('Service Starts At (PHP)')
                        ->numeric()
                        ->minValue(0),
                    Forms\Components\TextInput::make('contact_number')
                        ->label('Primary Phone')
                        ->required()
                        ->maxLength(30),
                    Forms\Components\TextInput::make('emergency_contact')
                        ->label('Emergency Hotline')
                        ->maxLength(30),
                    Forms\Components\TextInput::make('years_experience')
                        ->label('Years Experience')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(60),
                ]),
                Forms\Components\Textarea::make('bio')
                    ->label('Shop Bio')
                    ->maxLength(1000)
                    ->rows(3),
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\Toggle::make('offers_vulcanizing')
                        ->label('Offers Vulcanizing / Tire Repair'),
                    Forms\Components\Toggle::make('offers_mobile_rescue')
                        ->label('Roadside Mobile Rescue')
                        ->helperText('Turn off for Walk-In Shop Only.'),
                    Forms\Components\Toggle::make('is_24_7')->label('24/7 Emergency Service'),
                    Forms\Components\Toggle::make('offers_towing')->label('Offers Towing / Recovery'),
                ]),
            ])
            ->action(function (Mechanic $record, array $data): void {
                $tracked = [
                    'shop_name',
                    'specialization',
                    'address',
                    'diagnostic_fee_base',
                    'service_fee_starts_at',
                    'contact_number',
                    'emergency_contact',
                    'years_experience',
                    'bio',
                    'offers_vulcanizing',
                    'offers_mobile_rescue',
                    'is_24_7',
                    'offers_towing',
                ];
                $before = $record->only($tracked);

                $record->update($data);

                AdminAuditLog::record(
                    action: 'mechanic.shop_updated',
                    target: $record,
                    before: $before,
                    after: $record->fresh()->only($tracked),
                    notes: 'Shop profile updated from God Mode.'
                );

                Notification::make()
                    ->title('Shop Profile Updated')
                    ->success()
                    ->send();
            });
    }

    private static function walletControlAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('wallet_control')
            ->label('Wallet')
            ->icon('heroicon-o-wallet')
            ->color('warning')
            ->fillForm(fn(Mechanic $record): array => [
                'operation' => 'credit',
                'type' => 'admin_adjustment',
                'is_frozen' => (bool) ($record->wallet?->is_frozen ?? false),
            ])
            ->form([
                Forms\Components\Select::make('operation')
                    ->label('Action')
                    ->options([
                        'credit' => 'Add Credits (+)',
                        'debit' => 'Deduct Credits (-)',
                        'freeze_toggle' => 'Update Freeze Status Only',
                    ])
                    ->required()
                    ->reactive(),
                Forms\Components\Select::make('type')
                    ->label('Ledger Category')
                    ->options([
                        'admin_adjustment' => 'Admin Adjustment',
                        'bonus' => 'Promo / Launch Bonus',
                        'refund' => 'Fee Refund',
                    ])
                    ->default('admin_adjustment')
                    ->visible(fn(Forms\Get $get): bool => $get('operation') !== 'freeze_toggle'),
                Forms\Components\TextInput::make('amount')
                    ->label('Amount (PHP)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(50000)
                    ->required(fn(Forms\Get $get): bool => $get('operation') !== 'freeze_toggle')
                    ->visible(fn(Forms\Get $get): bool => $get('operation') !== 'freeze_toggle'),
                Forms\Components\Toggle::make('is_frozen')
                    ->label('Freeze Wallet (Blocks Go Online)')
                    ->helperText('Freezing immediately sets the mechanic offline.'),
                Forms\Components\Textarea::make('notes')
                    ->label('Audit Reason / Notes')
                    ->required()
                    ->minLength(5)
                    ->placeholder('e.g., Refunded 10% fee for cancelled test job #42.'),
            ])
            ->action(function (Mechanic $record, array $data): void {
                $walletService = app(MechanicWalletService::class);
                $wallet = $walletService->getOrCreateWallet($record);

                if ($data['operation'] !== 'freeze_toggle') {
                    $raw = (float) $data['amount'];
                    $signed = $data['operation'] === 'debit' ? -abs($raw) : abs($raw);
                    $walletService->adminAdjustBalance(
                        mechanic: $record,
                        signedAmount: $signed,
                        type: $data['type'] ?? 'admin_adjustment',
                        notes: $data['notes'],
                        adminId: Auth::id()
                    );
                }

                $desiredFrozen = (bool) ($data['is_frozen'] ?? false);
                if ((bool) $wallet->fresh()->is_frozen !== $desiredFrozen) {
                    $walletService->setWalletFrozen(
                        mechanic: $record,
                        frozen: $desiredFrozen,
                        reason: $data['notes'],
                        adminId: Auth::id()
                    );
                }

                $newBalance = (float) ($record->wallet()->first()?->balance ?? 0);

                Notification::make()
                    ->title("Wallet Updated for {$record->name}")
                    ->body('New balance: ₱' . number_format($newBalance, 2))
                    ->success()
                    ->send();
            });
    }

    private static function approveAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('approve')
            ->label('Approve')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn(Mechanic $record): bool => $record->verification_status !== 'approved')
            ->requiresConfirmation()
            ->modalHeading('Approve Mechanic & Grant ₱200 Launch Bonus?')
            ->action(function (Mechanic $record): void {
                $before = $record->only(['is_verified', 'verification_status']);

                $record->update([
                    'is_verified' => true,
                    'verification_status' => 'approved',
                    'verified_by' => Auth::id(),
                    'verified_at' => now(),
                    'rejection_reason' => null,
                ]);

                $bonusTx = app(MechanicWalletService::class)
                    ->grantStarterBonusIfEligible($record, Auth::id());

                AdminAuditLog::record(
                    action: 'mechanic.approved',
                    target: $record,
                    before: $before,
                    after: $record->only(['is_verified', 'verification_status']),
                    notes: $bonusTx ? 'Approved with ₱200 starter credits.' : 'Approved (starter bonus previously granted).'
                );

                // On Approve:
                app(NotificationService::class)->notify(
                    userId: (int) $record->user_id,
                    category: 'kyc',
                    type: 'mechanic_kyc_approved',
                    title: 'Mechanic Account Approved!',
                    body: 'Your KYC verification passed. Switch to Mechanic Mode and go online to receive rescue jobs.',
                    actionRoute: '/(tabs)/profile',
                    meta: ['mechanic_id' => $record->id],
                );

                Notification::make()
                    ->title("Approved {$record->name}")
                    ->body($bonusTx ? '₱200.00 starter credits added to wallet.' : 'Mechanic Mode unlocked.')
                    ->success()
                    ->send();
            });
    }

    private static function rejectAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('reject')
            ->label('Reject')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn(Mechanic $record): bool => $record->verification_status === 'pending')
            ->form([
                Forms\Components\Textarea::make('rejection_reason')
                    ->label('Reason shown to applicant')
                    ->required()
                    ->minLength(8)
                    ->placeholder('e.g., Front ID photo is blurry. Please upload a clearer photo.'),
            ])
            ->action(function (Mechanic $record, array $data): void {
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

                // On Reject:
                app(NotificationService::class)->notify(
                    userId: (int) $record->user_id,
                    category: 'kyc',
                    type: 'mechanic_kyc_rejected',
                    title: 'Mechanic Application Needs Attention',
                    body: 'Reason: ' . ($data['rejection_reason'] ?? 'Please review and resubmit your KYC documents.'),
                    actionRoute: '/mechanic-apply',
                    meta: ['mechanic_id' => $record->id],
                );

                Notification::make()->title('Application Rejected')->warning()->send();
            });
    }

    private static function revokeAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('revoke')
            ->label('Suspend')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn(Mechanic $record): bool => $record->verification_status === 'approved')
            ->form([
                Forms\Components\Textarea::make('reason')
                    ->label('Suspension Reason')
                    ->required()
                    ->minLength(8),
            ])
            ->action(function (Mechanic $record, array $data): void {
                $before = $record->only(['is_verified', 'is_available', 'verification_status']);

                $record->update([
                    'is_verified' => false,
                    'is_available' => false,
                    'verification_status' => 'suspended',
                    'rejection_reason' => 'Suspended by Admin: ' . $data['reason'],
                ]);

                AdminAuditLog::record(
                    action: 'mechanic.suspended',
                    target: $record,
                    before: $before,
                    after: $record->only(['is_verified', 'is_available', 'verification_status']),
                    notes: $data['reason']
                );
                app(NotificationService::class)->notify(
                    userId: (int) $record->user_id,
                    category: 'kyc',
                    type: 'mechanic_kyc_suspended',
                    title: 'Mechanic Account Suspended',
                    body: 'Reason: ' . ($data['reason'] ?? 'Your mechanic access was suspended by an administrator.'),
                    actionRoute: '/(tabs)/profile',
                    meta: ['mechanic_id' => $record->id],
                );

                Notification::make()->title('Mechanic Suspended & Set Offline')->danger()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMechanics::route('/'),
        ];
    }
}