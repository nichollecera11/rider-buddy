<?php

namespace App\Filament\Resources\WalletTopupRequestResource\Pages;

use App\Filament\Resources\WalletTopupRequestResource;
use App\Models\Mechanic;
use App\Services\MechanicWalletService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageWalletTopupRequests extends ManageRecords
{
    protected static string $resource = WalletTopupRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('grant_free_topup')
                ->label('Grant Free Credits')
                ->icon('heroicon-o-bolt')
                ->color('primary')
                ->modalHeading('God Mode: Grant Free Mechanic Credits')
                ->modalDescription('Instantly adds service credits to a mechanic’s wallet with no GCash receipt required. Logged to Audit Trail.')
                ->modalSubmitActionLabel('Credit Wallet Now')
                ->form([
                    Forms\Components\Select::make('mechanic_id')
                        ->label('Select Mechanic')
                        ->options(function (): array {
                            $options = [];
                            /** @var Mechanic $m */
                            foreach (Mechanic::with('wallet')->orderBy('name')->get() as $m) {
                                $shop = $m->shop_name ? " ({$m->shop_name})" : '';
                                $bal = number_format((float) ($m->wallet?->balance ?? 0), 2);
                                $options[$m->id] = "{$m->name}{$shop} — Bal: ₱{$bal}";
                            }

                            return $options;
                        })
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\TextInput::make('amount')
                        ->label('Free Credit Amount (PHP)')
                        ->numeric()
                        ->prefix('₱')
                        ->default(200)
                        ->minValue(1)
                        ->maxValue(50000)
                        ->required(),
                    Forms\Components\Select::make('type')
                        ->label('Credit Type (Shown in Mechanic Ledger)')
                        ->options([
                            'bonus' => 'Free Promo / Launch Bonus',
                            'admin_adjustment' => 'God Mode Direct Credit',
                            'refund' => 'Fee Refund',
                        ])
                        ->default('bonus')
                        ->required(),
                    Forms\Components\Textarea::make('notes')
                        ->label('Note (Visible in Ledger & Audit Trail)')
                        ->default('Complimentary service credits granted via God Mode.')
                        ->required()
                        ->maxLength(255)
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    $mechanic = Mechanic::findOrFail($data['mechanic_id']);

                    $tx = app(MechanicWalletService::class)->adminAdjustBalance(
                        mechanic: $mechanic,
                        signedAmount: abs((float) $data['amount']),
                        type: $data['type'],
                        notes: $data['notes'],
                        adminId: Auth::id()
                    );

                    Notification::make()
                        ->title('Credited ₱' . number_format((float) $data['amount'], 2) . " to {$mechanic->name}")
                        ->body('New wallet balance: ₱' . number_format((float) $tx->balance_after, 2))
                        ->success()
                        ->send();
                }),
        ];
    }
}