<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConversationResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\Conversation;
use App\Models\Message;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ConversationResource extends Resource
{
    protected static ?string $model = Conversation::class;
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'Chat Inspector';
    protected static ?int $navigationSort = 6;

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

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Thread Overview')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('Thread #'),
                    Infolists\Components\TextEntry::make('type')
                        ->badge()
                        ->color(fn (string $state): string => $state === 'consultation' ? 'warning' : 'info'),
                    Infolists\Components\TextEntry::make('locked_at')
                        ->label('Lock Status')
                        ->formatStateUsing(fn ($state, Conversation $record) => $record->isLocked() ? 'Locked' : 'Open')
                        ->badge()
                        ->color(fn ($state, Conversation $record) => $record->isLocked() ? 'danger' : 'success'),
                    Infolists\Components\TextEntry::make('rider.name')->label('Rider / Buyer')->weight('bold'),
                    Infolists\Components\TextEntry::make('counterpart.name')->label('Mechanic / Seller')->weight('bold'),
                    Infolists\Components\TextEntry::make('last_message_at')->label('Last Activity')->dateTime(),
                ]),

            Infolists\Components\Section::make('Message Transcript (Read-Only)')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('messages')
                        ->label('')
                        ->schema([
                            Infolists\Components\TextEntry::make('sender.name')
                                ->label('Sender')
                                ->weight('bold'),
                            Infolists\Components\TextEntry::make('created_at')
                                ->label('Sent')
                                ->dateTime(),
                            Infolists\Components\TextEntry::make('body')
                                ->label('Message')
                                ->default('[Photo attachment]')
                                ->columnSpanFull(),
                            Infolists\Components\TextEntry::make('attachment_path')
                                ->label('Private Photo')
                                ->visible(fn (Message $record): bool => $record->hasAttachment())
                                ->formatStateUsing(fn () => 'Open Attachment')
                                ->url(fn (Message $record): string => route('admin.private.chat-attachment', $record), shouldOpenInNewTab: true)
                                ->color('primary')
                                ->columnSpanFull(),
                        ])
                        ->columns(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'consultation' ? 'warning' : 'info'),
                Tables\Columns\TextColumn::make('rider.name')->label('Rider / Buyer')->searchable(),
                Tables\Columns\TextColumn::make('counterpart.name')->label('Mechanic / Seller')->searchable(),
                Tables\Columns\TextColumn::make('messages_count')
                    ->counts('messages')
                    ->label('Msgs')
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_message_preview')
                    ->label('Last Message')
                    ->limit(45),
                Tables\Columns\TextColumn::make('last_message_at')
                    ->label('Activity')
                    ->since(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'consultation' => 'SOS Consultation',
                        'marketplace' => 'Marketplace',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Inspect'),

                Tables\Actions\Action::make('lock_thread')
                    ->label('Lock')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->visible(fn (Conversation $record): bool => $record->locked_at === null)
                    ->form([
                        Forms\Components\Textarea::make('notes')
                            ->label('Moderation / Dispute Note')
                            ->required()
                            ->minLength(5),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        $record->update(['locked_at' => now()]);
                        AdminAuditLog::record(
                            action: 'conversation.locked',
                            target: $record,
                            before: ['locked_at' => null],
                            after: ['locked_at' => $record->locked_at?->toIso8601String()],
                            notes: $data['notes']
                        );
                        Notification::make()->title("Thread #{$record->id} Locked")->warning()->send();
                    }),

                Tables\Actions\Action::make('unlock_thread')
                    ->label('Unlock')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->visible(fn (Conversation $record): bool => $record->locked_at !== null)
                    ->form([
                        Forms\Components\Textarea::make('notes')
                            ->label('Unlock Reason')
                            ->required()
                            ->minLength(5),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        $before = ['locked_at' => $record->locked_at?->toIso8601String()];
                        $record->update(['locked_at' => null]);
                        AdminAuditLog::record(
                            action: 'conversation.unlocked',
                            target: $record,
                            before: $before,
                            after: ['locked_at' => null],
                            notes: $data['notes']
                        );
                        Notification::make()->title("Thread #{$record->id} Unlocked")->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageConversations::route('/'),
        ];
    }
}