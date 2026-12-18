<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LtoComplianceResource\Pages;
use App\Models\AdminAuditLog;
use App\Models\LTOCompliance;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use App\Services\NotificationService;


class LtoComplianceResource extends Resource
{
    protected static ?string $model = LTOCompliance::class;
    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationGroup = 'God Mode Operations';
    protected static ?string $navigationLabel = 'LTO Verification Desk';
    protected static ?string $modelLabel = 'LTO Submission';
    protected static ?string $pluralModelLabel = 'LTO Submissions';
    protected static ?int $navigationSort = 4;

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

    public static function getNavigationBadge(): ?string
    {
        $pendingCount = static::getModel()::where('status', 'pending')->count();

        return $pendingCount > 0 ? (string) $pendingCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'user_motorcycle.user:id,name,email',
            'user_motorcycle.brand:id,name',
            'verifier:id,name',
            'media',
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Motorcycle & Registration Details')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('user_motorcycle.user.name')
                        ->label('Rider Name')
                        ->weight('bold'),
                    Infolists\Components\TextEntry::make('user_motorcycle.user.email')
                        ->label('Rider Email'),
                    Infolists\Components\TextEntry::make('motorcycle_label')
                        ->label('Motorcycle')
                        ->state(function (LTOCompliance $record): string {
                            $bike = $record->user_motorcycle;
                            if (!$bike) {
                                return 'Archived / Unavailable';
                            }

                            return trim(($bike->brand?->name ? $bike->brand->name . ' ' : '') . ($bike->model ?? 'Motorcycle'));
                        }),
                    Infolists\Components\TextEntry::make('plate_number')
                        ->label('Plate Number')
                        ->copyable()
                        ->weight('bold'),
                    Infolists\Components\TextEntry::make('mv_file_number')
                        ->label('MV File Number')
                        ->copyable()
                        ->weight('bold')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('cr_number')
                        ->label('CR Number')
                        ->copyable()
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('or_number')
                        ->label('Latest OR Number')
                        ->copyable()
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('or_date')
                        ->label('OR Payment Date')
                        ->date('M d, Y')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('lto_field_office')
                        ->label('LTO Field Office')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('engine_number')
                        ->label('Engine Number')
                        ->copyable(),
                    Infolists\Components\TextEntry::make('chassis_number')
                        ->label('Chassis Number')
                        ->copyable(),
                    Infolists\Components\TextEntry::make('registration_expiry')
                        ->label('Registration Expiry')
                        ->date('M d, Y')
                        ->color(fn(LTOCompliance $record): string => self::expiryColor($record->registration_expiry)),
                    Infolists\Components\TextEntry::make('status')
                        ->badge()
                        ->color(fn(string $state): string => match ($state) {
                            'approved' => 'success',
                            'pending' => 'warning',
                            'rejected' => 'danger',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('verifier.name')
                        ->label('Reviewed By')
                        ->placeholder('Not yet reviewed'),
                    Infolists\Components\TextEntry::make('verified_at')
                        ->label('Reviewed At')
                        ->dateTime('M d, Y h:i A')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('remarks')
                        ->visible(fn(LTOCompliance $record): bool => filled($record->remarks))
                        ->columnSpan(2),
                    Infolists\Components\TextEntry::make('rejection_reason')
                        ->label('Rejection Reason')
                        ->visible(fn(LTOCompliance $record): bool => filled($record->rejection_reason))
                        ->color('danger')
                        ->columnSpanFull(),
                ]),

            Infolists\Components\Section::make('Private LTO Documents (CR & Official Receipt)')
                ->description('Verify that the MV File Number and Plate Number match across both the permanent CR and the latest OR.')
                ->schema([
                    Infolists\Components\TextEntry::make('or_cr_preview')
                        ->label('')
                        ->state(function (LTOCompliance $record): HtmlString {
                            $crPath = $record->resolveDocumentPath('cr');
                            $orPath = $record->resolveDocumentPath('or');

                            $isLegacyCombined = filled($crPath)
                                && $crPath === $orPath
                                && blank($record->cr_file_path)
                                && blank($record->or_file_path);

                            $slots = $isLegacyCombined
                                ? ['cr' => ['label' => 'LEGACY COMBINED OR/CR', 'path' => $crPath]]
                                : [
                                    'cr' => ['label' => 'CERTIFICATE OF REGISTRATION (CR)', 'path' => $crPath],
                                    'or' => ['label' => 'LATEST OFFICIAL RECEIPT (OR)', 'path' => $orPath],
                                ];

                            $cards = collect($slots)
                                ->map(function (array $item, string $slot) use ($record): string {
                                    $label = e($item['label']);
                                    $path = $item['path'];

                                    if (!filled($path)) {
                                        return <<<HTML
                                            <div style="border:1px dashed #d1d5db;border-radius:10px;padding:16px;background:#fafafa;">
                                                <div style="font-size:11px;font-weight:700;margin-bottom:6px;color:#374151;">{$label}</div>
                                                <p style="font-size:13px;color:#6b7280;margin:0;">No file uploaded for this slot.</p>
                                            </div>
                                        HTML;
                                    }

                                    $url = route('admin.private.lto-document', [
                                        'ltoCompliance' => $record->id,
                                        'slot' => $slot,
                                    ]);
                                    $isPdf = str_ends_with(strtolower($path), '.pdf');

                                    $body = $isPdf
                                        ? <<<HTML
                                            <a href="{$url}" target="_blank" rel="noopener" style="display:inline-block;margin-bottom:8px;padding:6px 12px;border-radius:8px;background:#1f2937;color:#fff;font-weight:600;font-size:12px;text-decoration:none;">
                                                Open PDF in New Tab
                                            </a>
                                            <iframe src="{$url}" style="width:100%;height:340px;border:1px solid #e5e7eb;border-radius:8px;"></iframe>
                                        HTML
                                        : <<<HTML
                                            <a href="{$url}" target="_blank" rel="noopener" title="Click to open full resolution">
                                                <img src="{$url}" alt="{$label}" style="width:100%;max-height:340px;object-fit:contain;border-radius:8px;background:#111;" />
                                            </a>
                                        HTML;

                                    return <<<HTML
                                        <div style="border:1px solid #e5e7eb;border-radius:10px;padding:12px;background:#fafafa;">
                                            <div style="font-size:11px;font-weight:700;margin-bottom:8px;color:#374151;">{$label}</div>
                                            {$body}
                                        </div>
                                    HTML;
                                })
                                ->implode('');

                            return new HtmlString("<div style=\"display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;\">{$cards}</div>");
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
                Tables\Columns\TextColumn::make('user_motorcycle.user.name')
                    ->label('Rider')
                    ->searchable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('motorcycle_label')
                    ->label('Motorcycle')
                    ->state(function (LTOCompliance $record): string {
                        $bike = $record->user_motorcycle;
                        if (!$bike) {
                            return 'Archived Bike';
                        }

                        return trim(($bike->brand?->name ? $bike->brand->name . ' ' : '') . ($bike->model ?? 'Motorcycle'));
                    }),
                Tables\Columns\TextColumn::make('plate_number')
                    ->label('Plate #')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('mv_file_number')
                    ->label('MV File / CR #')
                    ->searchable()
                    ->copyable()
                    ->placeholder('—')
                    ->description(fn(LTOCompliance $record): ?string => $record->cr_number ? "CR: {$record->cr_number}" : null),
                Tables\Columns\TextColumn::make('or_number')
                    ->label('Latest OR #')
                    ->searchable()
                    ->placeholder('—')
                    ->description(fn(LTOCompliance $record): ?string => $record->or_date ? 'Paid ' . Carbon::parse($record->or_date)->format('M d, Y') : null),
                Tables\Columns\TextColumn::make('registration_expiry')
                    ->label('Expiry')
                    ->date('M d, Y')
                    ->sortable()
                    ->color(fn(LTOCompliance $record): string => self::expiryColor($record->registration_expiry))
                    ->description(fn(LTOCompliance $record): string => self::expiryHelper($record->registration_expiry)),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->since()
                    ->label('Submitted'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->default('pending')
                    ->options([
                        'pending' => 'Pending Review',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
                Tables\Filters\Filter::make('expiring_or_expired')
                    ->label('Expired or Expiring (≤ 30 days)')
                    ->query(fn(Builder $query): Builder => $query->whereDate('registration_expiry', '<=', now()->addDays(30))),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Inspect OR/CR'),

                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn(LTOCompliance $record): bool => $record->isPending())
                    ->modalHeading('Approve LTO OR/CR Document?')
                    ->form([
                        Forms\Components\Textarea::make('remarks')
                            ->label('Internal / Rider Remarks (Optional)')
                            ->placeholder('e.g., Plate, engine, and chassis numbers verified against OR/CR.')
                            ->rows(2),
                    ])
                    ->action(function (LTOCompliance $record, array $data): void {
                        if (!$record->isPending()) {
                            Notification::make()
                                ->title("Record already {$record->status}")
                                ->warning()
                                ->send();
                            return;
                        }

                        $before = $record->only(['status', 'rejection_reason', 'remarks', 'verified_by', 'verified_at']);

                        $record->update([
                            'status' => 'approved',
                            'rejection_reason' => null,
                            'remarks' => $data['remarks'] ?? null,
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                        ]);

                        AdminAuditLog::record(
                            action: 'lto.approved',
                            target: $record,
                            before: $before,
                            after: $record->only(['status', 'remarks', 'verified_by', 'verified_at']),
                            notes: $data['remarks'] ?: "Approved OR/CR for plate {$record->plate_number}."
                        );
                        if ($record->userMotorcycle?->user_id) {
                            app(NotificationService::class)->notify(
                                userId: (int) $record->userMotorcycle->user_id,
                                category: 'kyc',
                                type: 'lto_approved',
                                title: 'LTO OR/CR Verified',
                                body: "Plate {$record->plate_number} is now verified in your Digital Garage.",
                                actionRoute: "/motorcycle/{$record->user_motorcycle_id}",
                                meta: ['user_motorcycle_id' => $record->user_motorcycle_id],
                            );
                        }

                        Notification::make()
                            ->title("Approved LTO ({$record->plate_number})")
                            ->body('Rider vault badge is now Verified.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn(LTOCompliance $record): bool => $record->isPending())
                    ->modalHeading('Reject LTO OR/CR Submission')
                    ->form([
                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('Reason shown to rider')
                            ->required()
                            ->minLength(5)
                            ->placeholder('e.g., Engine/chassis number is blurry or does not match the uploaded OR/CR.')
                            ->rows(3),
                        Forms\Components\Textarea::make('remarks')
                            ->label('Additional Notes (Optional)')
                            ->rows(2),
                    ])
                    ->action(function (LTOCompliance $record, array $data): void {
                        if (!$record->isPending()) {
                            Notification::make()
                                ->title("Record already {$record->status}")
                                ->warning()
                                ->send();
                            return;
                        }

                        $before = $record->only(['status', 'rejection_reason', 'remarks', 'verified_by', 'verified_at']);

                        $record->update([
                            'status' => 'rejected',
                            'rejection_reason' => $data['rejection_reason'],
                            'remarks' => $data['remarks'] ?? null,
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                        ]);

                        AdminAuditLog::record(
                            action: 'lto.rejected',
                            target: $record,
                            before: $before,
                            after: $record->only(['status', 'rejection_reason', 'remarks', 'verified_by', 'verified_at']),
                            notes: $data['rejection_reason']
                        );

                        // On Reject:
                        if ($record->userMotorcycle?->user_id) {
                            app(NotificationService::class)->notify(
                                userId: (int) $record->userMotorcycle->user_id,
                                category: 'kyc',
                                type: 'lto_rejected',
                                title: 'LTO OR/CR Needs Resubmission',
                                body: 'Reason: ' . ($data['rejection_reason'] ?? 'Document could not be verified.'),
                                actionRoute: "/motorcycle/{$record->user_motorcycle_id}",
                                meta: ['user_motorcycle_id' => $record->user_motorcycle_id],
                            );
                        }

                        Notification::make()
                            ->title("Rejected LTO ({$record->plate_number})")
                            ->body('Rider can now see the reason and resubmit.')
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLtoCompliances::route('/'),
        ];
    }

    private static function expiryColor($expiry): string
    {
        if (!$expiry) {
            return 'gray';
        }

        $days = now()->startOfDay()->diffInDays(Carbon::parse($expiry)->startOfDay(), false);

        if ($days < 0) {
            return 'danger';
        }

        return $days <= 30 ? 'warning' : 'success';
    }

    private static function expiryHelper($expiry): string
    {
        if (!$expiry) {
            return 'No expiry date';
        }

        $days = (int) now()->startOfDay()->diffInDays(Carbon::parse($expiry)->startOfDay(), false);

        if ($days < 0) {
            return 'Expired ' . abs($days) . 'd ago';
        }

        if ($days === 0) {
            return 'Expires today';
        }

        return "{$days}d left";
    }
}