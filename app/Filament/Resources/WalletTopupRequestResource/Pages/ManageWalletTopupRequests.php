<?php

namespace App\Filament\Resources\WalletTopupRequestResource\Pages;

use App\Filament\Resources\WalletTopupRequestResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageWalletTopupRequests extends ManageRecords
{
    protected static string $resource = WalletTopupRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
