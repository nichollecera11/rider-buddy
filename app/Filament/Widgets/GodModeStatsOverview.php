<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ConsultationResource;
use App\Filament\Resources\MechanicResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\WalletTopupRequestResource;
use App\Models\Consultation;
use App\Models\LTOCompliance;
use App\Models\Mechanic;
use App\Models\PartOrder;
use App\Models\User;
use App\Models\WalletTopupRequest;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use App\Filament\Resources\RiderVerificationResource;

class GodModeStatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;
    protected static ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $pendingMechanics = Mechanic::where('verification_status', 'pending')->count();
        $approvedMechanics = Mechanic::where('verification_status', 'approved')->where('is_verified', true)->count();
        $onlineMechanics = Mechanic::where('verification_status', 'approved')
            ->where('is_verified', true)
            ->where('is_available', true)
            ->count();

        $pendingTopupsCount = WalletTopupRequest::where('status', 'pending')->count();
        $pendingTopupsAmount = (float) WalletTopupRequest::where('status', 'pending')->sum('amount');

        $activeSosCount = Consultation::whereIn('status', ['pending', 'accepted', 'ongoing'])->count();
        $pendingLtoCount = LTOCompliance::where('status', 'pending')->count();
        $pendingRiderIds = User::where('rider_verification_status', 'pending')->count();
        $verifiedRiders = User::where('rider_verification_status', 'approved')->count();

        $activeOrdersCount = PartOrder::whereIn('status', ['pending', 'confirmed', 'ready'])->count();
        $totalUsers = User::where('is_banned', false)->count();
        $bannedUsers = User::where('is_banned', true)->count();

        return [
            Stat::make('Pending Mechanic KYCs', $pendingMechanics)
                ->description("{$onlineMechanics} online / {$approvedMechanics} approved")
                ->descriptionIcon('heroicon-m-wrench-screwdriver')
                ->color($pendingMechanics > 0 ? 'warning' : 'success')
                ->url(MechanicResource::getUrl('index')),

            Stat::make('Pending Rider IDs', $pendingRiderIds)
                ->description("{$verifiedRiders} verified riders")
                ->descriptionIcon('heroicon-m-shield-check')
                ->color($pendingRiderIds > 0 ? 'warning' : 'success')
                ->url(RiderVerificationResource::getUrl('index')),

            Stat::make('Pending GCash Top-Ups', $pendingTopupsCount)
                ->description('₱' . number_format($pendingTopupsAmount, 2) . ' awaiting verification')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($pendingTopupsCount > 0 ? 'warning' : 'success')
                ->url(WalletTopupRequestResource::getUrl('index')),

            Stat::make('Live SOS & Consultations', $activeSosCount)
                ->description('Pending, accepted, or ongoing')
                ->descriptionIcon('heroicon-m-bolt')
                ->color($activeSosCount > 0 ? 'danger' : 'gray')
                ->url(ConsultationResource::getUrl('index')),

            Stat::make('Pending LTO OR/CRs', $pendingLtoCount)
                ->description('Awaiting compliance check')
                ->descriptionIcon('heroicon-m-identification')
                ->color($pendingLtoCount > 0 ? 'warning' : 'success'),

            Stat::make('Active Part Orders', $activeOrdersCount)
                ->description('Pending, confirmed, or ready')
                ->descriptionIcon('heroicon-m-shopping-bag')
                ->color($activeOrdersCount > 0 ? 'info' : 'gray'),

            Stat::make('Active Platform Users', $totalUsers)
                ->description("{$bannedUsers} banned accounts")
                ->descriptionIcon('heroicon-m-users')
                ->color('primary')
                ->url(UserResource::getUrl('index')),
        ];
    }
}