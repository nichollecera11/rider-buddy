<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\User;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class UserResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'Users & Roles';
    protected static ?int $navigationSort = 5;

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
            Infolists\Components\Section::make('Account Overview')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('User ID'),
                    Infolists\Components\TextEntry::make('name')->weight('bold'),
                    Infolists\Components\TextEntry::make('email')->copyable(),
                    Infolists\Components\TextEntry::make('role')
                        ->badge()
                        ->color(fn (string $state): string => match ($state) {
                            'admin' => 'danger',
                            'mechanic' => 'warning',
                            default => 'info',
                        }),
                    Infolists\Components\IconEntry::make('is_active')
                        ->label('Active')
                        ->boolean(),
                    Infolists\Components\IconEntry::make('is_banned')
                        ->label('Banned')
                        ->boolean(),
                    Infolists\Components\TextEntry::make('created_at')
                        ->label('Registered')
                        ->dateTime(),
                    Infolists\Components\TextEntry::make('ban_reason')
                        ->label('Ban Reason')
                        ->color('danger')
                        ->visible(fn (User $record): bool => filled($record->ban_reason))
                        ->columnSpanFull(),
                ]),

            Infolists\Components\Section::make('Linked Profiles & Activity')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('mechanic.shop_name')
                        ->label('Mechanic Shop')
                        ->default('None'),
                    Infolists\Components\TextEntry::make('mechanic.verification_status')
                        ->label('Mechanic KYC')
                        ->badge()
                        ->default('none'),
                    Infolists\Components\TextEntry::make('seller.shop_name')
                        ->label('Marketplace Store')
                        ->default('None'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('role')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'admin' => 'danger',
                        'mechanic' => 'warning',
                        default => 'info',
                    }),
                Tables\Columns\TextColumn::make('mechanic.verification_status')
                    ->label('Mechanic KYC')
                    ->badge()
                    ->default('none')
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
                Tables\Columns\IconColumn::make('is_banned')
                    ->label('Banned')
                    ->boolean()
                    ->trueColor('danger')
                    ->falseColor('gray'),
                Tables\Columns\TextColumn::make('created_at')
                    ->since()
                    ->label('Joined'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->options([
                        'rider' => 'Rider',
                        'mechanic' => 'Mechanic',
                        'admin' => 'Super Admin',
                    ]),
                Tables\Filters\TernaryFilter::make('is_banned')
                    ->label('Ban Status')
                    ->trueLabel('Banned Only')
                    ->falseLabel('Not Banned'),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Active Status'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Inspect'),

                Tables\Actions\Action::make('change_role')
                    ->label('Role')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->visible(fn (User $record): bool => $record->id !== Auth::id())
                    ->form([
                        Forms\Components\Select::make('role')
                            ->label('Account Role')
                            ->options([
                                'rider' => 'Rider (Standard User)',
                                'mechanic' => 'Mechanic',
                                'admin' => 'Super Admin (God Mode Access)',
                            ])
                            ->default(fn (User $record): string => $record->role)
                            ->required(),
                        Forms\Components\Textarea::make('notes')
                            ->label('Audit Note')
                            ->required()
                            ->minLength(5),
                    ])
                    ->action(function (User $record, array $data): void {
                        if ($record->id === Auth::id()) {
                            Notification::make()->title('Cannot change your own role')->danger()->send();
                            return;
                        }

                        $before = $record->only(['role']);
                        $record->update(['role' => $data['role']]);

                        AdminAuditLog::record(
                            action: 'user.role_updated',
                            target: $record,
                            before: $before,
                            after: $record->only(['role']),
                            notes: $data['notes']
                        );

                        Notification::make()
                            ->title("Updated {$record->name} to {$data['role']}")
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('ban')
                    ->label('Ban')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (User $record): bool => ! $record->is_banned && $record->id !== Auth::id() && ! $record->isAdmin())
                    ->form([
                        Forms\Components\Textarea::make('ban_reason')
                            ->label('Ban Reason (Shown if user attempts login)')
                            ->required()
                            ->minLength(8)
                            ->placeholder('e.g., Fraudulent SOS requests / repeated no-shows.'),
                    ])
                    ->action(function (User $record, array $data): void {
                        $before = $record->only(['is_active', 'is_banned', 'ban_reason']);

                        $record->update([
                            'is_banned' => true,
                            'is_active' => false,
                            'ban_reason' => $data['ban_reason'],
                        ]);

                        // Revoke all Sanctum mobile API tokens immediately
                        $record->tokens()->delete();

                        // Force any linked mechanic profile offline
                        if ($record->mechanic) {
                            $record->mechanic->update(['is_available' => false]);
                        }

                        AdminAuditLog::record(
                            action: 'user.banned',
                            target: $record,
                            before: $before,
                            after: $record->only(['is_active', 'is_banned', 'ban_reason']),
                            notes: $data['ban_reason']
                        );

                        Notification::make()
                            ->title("Banned {$record->name} & Revoked Tokens")
                            ->danger()
                            ->send();
                    }),

                Tables\Actions\Action::make('unban')
                    ->label('Unban')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (User $record): bool => (bool) $record->is_banned)
                    ->form([
                        Forms\Components\Textarea::make('notes')
                            ->label('Unban Note')
                            ->required()
                            ->minLength(5),
                    ])
                    ->action(function (User $record, array $data): void {
                        $before = $record->only(['is_active', 'is_banned', 'ban_reason']);

                        $record->update([
                            'is_banned' => false,
                            'is_active' => true,
                            'ban_reason' => null,
                        ]);

                        AdminAuditLog::record(
                            action: 'user.unbanned',
                            target: $record,
                            before: $before,
                            after: $record->only(['is_active', 'is_banned', 'ban_reason']),
                            notes: $data['notes']
                        );

                        Notification::make()
                            ->title("Unbanned {$record->name}")
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUsers::route('/'),
        ];
    }
}