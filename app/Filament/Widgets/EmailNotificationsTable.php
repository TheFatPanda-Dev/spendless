<?php

namespace App\Filament\Widgets;

use App\Models\AppSetting;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Which automatic emails SpendLess sends, each with an on/off switch.
 */
class EmailNotificationsTable extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Email notifications')
            ->description('Automatic emails sent to users. Switch one off to stop sending it to everyone.')
            ->records(fn (): array => collect(AppSetting::EMAIL_NOTIFICATIONS)
                ->map(fn (array $notification, string $key): array => [
                    'key' => $key,
                    ...$notification,
                    'enabled' => AppSetting::emailEnabled($key),
                ])
                ->all())
            ->paginated(false)
            ->columns([
                ToggleColumn::make('enabled')
                    ->label('On')
                    ->updateStateUsing(function (array $record, bool $state): bool {
                        AppSetting::putValue($record['key'], $state ? '1' : '0');

                        return $state;
                    }),
                TextColumn::make('label')
                    ->label('Email')
                    ->weight('medium'),
                TextColumn::make('description')
                    ->label('Sent')
                    ->wrap()
                    ->color('gray'),
            ]);
    }
}
