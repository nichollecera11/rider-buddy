<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WalletTopupRequestResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\WalletTopupRequest;
use App\Services\MechanicWalletService;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class WalletTopupRequestResource extends Resource
{
    protected static ?string $model = WalletTopupRequest::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'GCash Top-Up Desk';
    protected static ?int $navigationSort = 2;
    
    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('GCash Payment Verification')
                ->columns(2)
                ->schema([
                    Infolists\Components\TextEntry::make('mechanic.name')->label('Mechanic'),
                    Infolists\Components\TextEntry::make('mechanic.shop_name')->label('Shop'),
                    Infolists\Components\TextEntry::make('amount')->money('PHP')->weight('bold'),
                    Infolists\Components\TextEntry::make('gcash_reference_no')->label('GCash Ref #')->copyable(),
                    Infolists\Components\TextEntry::make('status')->badge(),
                    Infolists\Components\TextEntry::make('created_at')->dateTime(),
                    Infolists\Components\TextEntry::make('receipt_preview')
                        ->label('Uploaded GCash Receipt')
                        ->columnSpanFull()
                        ->state(function (WalletTopupRequest $record): HtmlString {
                            $url = route('admin.private.topup-receipt', $record);
                            return new HtmlString(
                                "<a href=\"{$url}\" target=\"_blank\"><img src=\"{$url}\" style=\"max-height:360px;border-radius:10px;border:1px solid #e5e7eb;\" /></a>"
                            );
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
                Tables\Columns\TextColumn::make('mechanic.name')->label('Mechanic')->searchable(),
                Tables\Columns\TextColumn::make('amount')->money('PHP')->weight('bold'),
                Tables\Columns\TextColumn::make('gcash_reference_no')->label('GCash Ref #')->searchable()->copyable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')->since()->label('Submitted'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->default('pending')
                    ->options([
                        'pending' => 'Pending Verification',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Receipt'),

                Tables\Actions\Action::make('approve_topup')
                    ->label('Verify & Credit')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (WalletTopupRequest $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalHeading('Confirm GCash Receipt & Credit Wallet?')
                    ->action(function (WalletTopupRequest $record) {
                        app(MechanicWalletService::class)->approveTopup($record, auth()->id());

                        Notification::make()
                            ->title('Wallet Credited')
                            ->body('₱' . number_format((float) $record->amount, 2) . ' added to ' . $record->mechanic->name)
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject_topup')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (WalletTopupRequest $record) => $record->status === 'pending')
                    ->form([
                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('Rejection Reason')
                            ->required()
                            ->placeholder('e.g., GCash reference number not found in statement.'),
                    ])
                    ->action(function (WalletTopupRequest $record, array $data) {
                        $record->update([
                            'status' => 'rejected',
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'rejection_reason' => $data['rejection_reason'],
                        ]);

                        AdminAuditLog::record(
                            action: 'wallet.topup_rejected',
                            target: $record,
                            before: ['status' => 'pending'],
                            after: ['status' => 'rejected', 'rejection_reason' => $data['rejection_reason']],
                            notes: $data['rejection_reason']
                        );

                        Notification::make()->title('Top-Up Rejected')->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageWalletTopupRequests::route('/'),
        ];
    }
}