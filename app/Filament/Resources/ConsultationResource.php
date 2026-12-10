<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConsultationResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\Consultation;
use App\Models\Mechanic;
use App\Services\MechanicWalletService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ConsultationResource extends Resource
{
    protected static ?string $model = Consultation::class;
    protected static ?string $navigationIcon = 'heroicon-o-bolt';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'Live SOS & Overrides';
    protected static ?int $navigationSort = 3;

    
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('consultation_type')->badge()->color('warning'),
                Tables\Columns\TextColumn::make('user.name')->label('Rider')->searchable(),
                Tables\Columns\TextColumn::make('mechanic.name')->label('Assigned Mechanic')->default('Unassigned')->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'ongoing' => 'success',
                        'accepted' => 'info',
                        'pending' => 'warning',
                        'completed' => 'primary',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('agreed_diagnostic_fee')->label('Fee')->money('PHP'),
                Tables\Columns\TextColumn::make('created_at')->since()->label('Created'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'accepted' => 'Accepted',
                        'ongoing' => 'Ongoing',
                        'completed' => 'Completed',
                        'cancelled' => 'Cancelled',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('reassign')
                    ->label('Reassign')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('info')
                    ->visible(fn (Consultation $record) => in_array($record->status, ['pending', 'accepted', 'ongoing'], true))
                    ->form([
                        Forms\Components\Select::make('mechanic_id')
                            ->label('New Verified Mechanic')
                            ->options(fn () => Mechanic::where('verification_status', 'approved')
                                ->where('is_verified', true)
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        Forms\Components\Textarea::make('notes')
                            ->label('Admin Override Note')
                            ->required(),
                    ])
                    ->action(function (Consultation $record, array $data) {
                        $before = $record->only(['mechanic_id', 'status']);
                        $record->update([
                            'mechanic_id' => $data['mechanic_id'],
                            'status' => $record->status === 'pending' ? 'accepted' : $record->status,
                        ]);

                        AdminAuditLog::record(
                            action: 'consultation.force_reassigned',
                            target: $record,
                            before: $before,
                            after: $record->only(['mechanic_id', 'status']),
                            notes: $data['notes']
                        );

                        Notification::make()->title("Consultation #{$record->id} Reassigned")->success()->send();
                    }),

                Tables\Actions\Action::make('bypass_qr')
                    ->label('Bypass QR')
                    ->icon('heroicon-o-qr-code')
                    ->color('warning')
                    ->visible(fn (Consultation $record) => $record->status === 'accepted')
                    ->form([
                        Forms\Components\Textarea::make('notes')
                            ->label('Reason for Manual Arrival Override')
                            ->placeholder('e.g., Rider phone battery died after mechanic arrived on site.')
                            ->required(),
                    ])
                    ->action(function (Consultation $record, array $data) {
                        $before = $record->only(['status', 'arrived_at']);
                        $record->update([
                            'status' => 'ongoing',
                            'arrived_at' => now(),
                        ]);

                        AdminAuditLog::record(
                            action: 'consultation.qr_bypassed',
                            target: $record,
                            before: $before,
                            after: $record->only(['status', 'arrived_at']),
                            notes: $data['notes']
                        );

                        Notification::make()->title("Consultation #{$record->id} Set to Ongoing")->success()->send();
                    }),

                Tables\Actions\Action::make('force_complete')
                    ->label('Force Complete')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (Consultation $record) => in_array($record->status, ['accepted', 'ongoing'], true))
                    ->form([
                        Forms\Components\Textarea::make('notes')->label('Admin Completion Note')->required(),
                    ])
                    ->action(function (Consultation $record, array $data) {
                        $before = $record->only(['status', 'completed_at']);
                        $record->update([
                            'status' => 'completed',
                            'completed_at' => now(),
                        ]);

                        app(MechanicWalletService::class)->deductConsultationCommission($record);

                        AdminAuditLog::record(
                            action: 'consultation.force_completed',
                            target: $record,
                            before: $before,
                            after: $record->only(['status', 'completed_at']),
                            notes: $data['notes']
                        );

                        Notification::make()->title("Consultation #{$record->id} Completed & Commission Processed")->success()->send();
                    }),

                Tables\Actions\Action::make('force_cancel')
                    ->label('Force Cancel')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (Consultation $record) => in_array($record->status, ['pending', 'accepted', 'ongoing'], true))
                    ->form([
                        Forms\Components\Textarea::make('notes')->label('Cancellation Reason')->required(),
                    ])
                    ->action(function (Consultation $record, array $data) {
                        $before = $record->only(['status']);
                        $record->update(['status' => 'cancelled']);

                        AdminAuditLog::record(
                            action: 'consultation.force_cancelled',
                            target: $record,
                            before: $before,
                            after: ['status' => 'cancelled'],
                            notes: $data['notes']
                        );

                        Notification::make()->title("Consultation #{$record->id} Cancelled")->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageConsultations::route('/'),
        ];
    }
}