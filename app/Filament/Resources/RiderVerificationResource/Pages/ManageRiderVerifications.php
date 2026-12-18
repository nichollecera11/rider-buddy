<?php

namespace App\Filament\Resources\RiderVerificationResource\Pages;

use App\Filament\Resources\RiderVerificationResource;
use App\Models\User;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageRiderVerifications extends ManageRecords
{
    protected static string $resource = RiderVerificationResource::class;

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Pending Review')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('rider_verification_status', 'pending'))
                ->badge(fn (): int => User::where('rider_verification_status', 'pending')->count())
                ->badgeColor('warning'),

            'approved' => Tab::make('Approved')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('rider_verification_status', 'approved'))
                ->badge(fn (): int => User::where('rider_verification_status', 'approved')->count())
                ->badgeColor('success'),

            'rejected' => Tab::make('Rejected')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('rider_verification_status', 'rejected'))
                ->badge(fn (): int => User::where('rider_verification_status', 'rejected')->count())
                ->badgeColor('danger'),

            'all' => Tab::make('All Submissions')
                ->badge(fn (): int => RiderVerificationResource::getEloquentQuery()->count()),
        ];
    }
}