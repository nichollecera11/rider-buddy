<?php

namespace App\Filament\Resources\MechanicResource\Pages;

use App\Filament\Resources\MechanicResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use App\Models\Mechanic;
use Filament\Resources\Components\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageMechanics extends ManageRecords
{
    protected static string $resource = MechanicResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All Mechanics')
                ->badge(fn (): int => Mechanic::count()),

            'pending' => Tab::make('Pending Review')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('verification_status', 'pending'))
                ->badge(fn (): int => Mechanic::where('verification_status', 'pending')->count())
                ->badgeColor('warning'),

            'approved' => Tab::make('Approved')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('verification_status', 'approved'))
                ->badge(fn (): int => Mechanic::where('verification_status', 'approved')->count())
                ->badgeColor('success'),

            'rejected' => Tab::make('Rejected')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('verification_status', 'rejected'))
                ->badge(fn (): int => Mechanic::where('verification_status', 'rejected')->count())
                ->badgeColor('gray'),

            'suspended' => Tab::make('Suspended')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('verification_status', 'suspended'))
                ->badge(fn (): int => Mechanic::where('verification_status', 'suspended')->count())
                ->badgeColor('danger'),
        ];
    }
}
