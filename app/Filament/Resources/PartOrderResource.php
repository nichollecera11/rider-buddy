<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PartOrderResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\Part;
use App\Models\PartOrder;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PartOrderResource extends Resource
{
    protected static ?string $model = PartOrder::class;
    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';
    protected static ?string $navigationGroup = 'Parts Marketplace';
    protected static ?string $navigationLabel = 'Part Orders';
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

    public static function getNavigationBadge(): ?string
    {
        $pending = PartOrder::where('status', PartOrder::STATUS_PENDING)->count();
        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'seller', 'motorcycle.brand', 'items']))
            ->columns([
                Tables\Columns\TextColumn::make('order_number')
                    ->label('Order #')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Rider')
                    ->searchable(),
                Tables\Columns\TextColumn::make('seller.shop_name')
                    ->label('Partner Shop')
                    ->searchable(),
                Tables\Columns\TextColumn::make('items_summary')
                    ->label('Items')
                    ->state(fn (PartOrder $record): string => $record->items
                        ->map(fn ($item) => "{$item->quantity}× {$item->part_name_snapshot}")
                        ->implode(', '))
                    ->limit(42)
                    ->wrap(),
                Tables\Columns\TextColumn::make('fulfillment_type')
                    ->label('Fulfillment')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === PartOrder::FULFILLMENT_MECHANIC_INSTALL ? 'Mechanic Install' : 'Shop Pickup')
                    ->color(fn (string $state) => $state === PartOrder::FULFILLMENT_MECHANIC_INSTALL ? 'warning' : 'info'),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total')
                    ->money('PHP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('platform_commission_amount')
                    ->label('Fee')
                    ->money('PHP'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        PartOrder::STATUS_PENDING => 'warning',
                        PartOrder::STATUS_CONFIRMED => 'info',
                        PartOrder::STATUS_READY => 'primary',
                        PartOrder::STATUS_COMPLETED => 'success',
                        PartOrder::STATUS_CANCELLED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->since()
                    ->label('Placed'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        PartOrder::STATUS_PENDING => 'Pending',
                        PartOrder::STATUS_CONFIRMED => 'Confirmed',
                        PartOrder::STATUS_READY => 'Ready for Pickup / Install',
                        PartOrder::STATUS_COMPLETED => 'Completed',
                        PartOrder::STATUS_CANCELLED => 'Cancelled',
                    ]),
                Tables\Filters\SelectFilter::make('fulfillment_type')
                    ->options([
                        PartOrder::FULFILLMENT_PICKUP => 'Shop Pickup',
                        PartOrder::FULFILLMENT_MECHANIC_INSTALL => 'Mechanic Install',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('confirm')
                    ->label('Confirm')
                    ->icon('heroicon-o-check')
                    ->color('info')
                    ->visible(fn (PartOrder $record) => $record->status === PartOrder::STATUS_PENDING)
                    ->action(function (PartOrder $record) {
                        $before = ['status' => $record->status];
                        $record->update(['status' => PartOrder::STATUS_CONFIRMED]);

                        AdminAuditLog::record(
                            action: 'part_order.confirmed',
                            target: $record,
                            before: $before,
                            after: ['status' => PartOrder::STATUS_CONFIRMED],
                            notes: "Order {$record->order_number} confirmed."
                        );

                        Notification::make()->title("Order {$record->order_number} Confirmed")->success()->send();
                    }),

                Tables\Actions\Action::make('mark_ready')
                    ->label('Mark Ready')
                    ->icon('heroicon-o-cube')
                    ->color('primary')
                    ->visible(fn (PartOrder $record) => $record->status === PartOrder::STATUS_CONFIRMED)
                    ->action(function (PartOrder $record) {
                        $before = ['status' => $record->status];
                        $record->update(['status' => PartOrder::STATUS_READY]);

                        AdminAuditLog::record(
                            action: 'part_order.marked_ready',
                            target: $record,
                            before: $before,
                            after: ['status' => PartOrder::STATUS_READY],
                            notes: "Order {$record->order_number} ready for handoff."
                        );

                        Notification::make()->title("Order {$record->order_number} Marked Ready")->success()->send();
                    }),

                Tables\Actions\Action::make('complete')
                    ->label('Complete')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PartOrder $record) => in_array($record->status, [PartOrder::STATUS_CONFIRMED, PartOrder::STATUS_READY], true))
                    ->action(function (PartOrder $record) {
                        $before = ['status' => $record->status];
                        $record->update([
                            'status' => PartOrder::STATUS_COMPLETED,
                            'completed_at' => now(),
                        ]);

                        AdminAuditLog::record(
                            action: 'part_order.completed',
                            target: $record,
                            before: $before,
                            after: ['status' => PartOrder::STATUS_COMPLETED],
                            notes: "Order {$record->order_number} completed."
                        );

                        Notification::make()->title("Order {$record->order_number} Completed")->success()->send();
                    }),

                Tables\Actions\Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (PartOrder $record) => in_array($record->status, [
                        PartOrder::STATUS_PENDING,
                        PartOrder::STATUS_CONFIRMED,
                        PartOrder::STATUS_READY,
                    ], true))
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Cancellation Reason')
                            ->required()
                            ->maxLength(300),
                    ])
                    ->action(function (PartOrder $record, array $data) {
                        DB::transaction(function () use ($record, $data) {
                            $locked = PartOrder::with('items')
                                ->where('id', $record->id)
                                ->lockForUpdate()
                                ->firstOrFail();

                            if (in_array($locked->status, [PartOrder::STATUS_COMPLETED, PartOrder::STATUS_CANCELLED], true)) {
                                return;
                            }

                            $before = ['status' => $locked->status];

                            foreach ($locked->items as $item) {
                                if ($item->part_id) {
                                    Part::where('id', $item->part_id)->increment('stock_quantity', $item->quantity);
                                }
                            }

                            $locked->update([
                                'status' => PartOrder::STATUS_CANCELLED,
                                'cancelled_reason' => $data['reason'],
                                'cancelled_at' => now(),
                            ]);

                            AdminAuditLog::record(
                                action: 'part_order.cancelled',
                                target: $locked,
                                before: $before,
                                after: ['status' => PartOrder::STATUS_CANCELLED],
                                notes: $data['reason']
                            );
                        });

                        Notification::make()->title("Order {$record->order_number} Cancelled & Stock Restored")->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePartOrders::route('/'),
        ];
    }
}