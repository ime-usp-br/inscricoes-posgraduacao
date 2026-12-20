<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FailedJobResource\Pages;
use App\Models\FailedJob;
use App\Services\FilaOperacionalService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

class FailedJobResource extends Resource
{
    protected static ?string $model = FailedJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static UnitEnum|string|null $navigationGroup = 'Gerenciamento';

    protected static ?int $navigationSort = 12;

    protected static ?string $navigationLabel = 'Jobs Falhados';

    protected static ?string $modelLabel = 'Job Falhado';

    protected static ?string $pluralModelLabel = 'Jobs Falhados';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identificação')
                    ->schema([
                        TextInput::make('uuid')
                            ->label('UUID')
                            ->disabled(),

                        TextInput::make('connection')
                            ->label('Conexão')
                            ->disabled(),

                        TextInput::make('queue')
                            ->label('Fila')
                            ->disabled(),

                        Placeholder::make('job_name')
                            ->label('Job')
                            ->content(fn (FailedJob $record): string => $record->nomeDoJob()),

                        Placeholder::make('failed_at')
                            ->label('Falhou em')
                            ->content(fn (FailedJob $record): string => $record->failed_at->format('d/m/Y H:i:s')),
                    ])
                    ->columns(3),

                Section::make('Payload')
                    ->schema([
                        Textarea::make('payload')
                            ->label('Payload')
                            ->disabled()
                            ->rows(12)
                            ->formatStateUsing(fn (FailedJob $record): string => $record->payloadFormatado())
                            ->columnSpanFull(),
                    ]),

                Section::make('Exceção')
                    ->description('Use "Reprocessar" para devolver o job à fila ou "Excluir" para descartá-lo definitivamente.')
                    ->schema([
                        Textarea::make('exception')
                            ->label('Stack trace')
                            ->disabled()
                            ->rows(12)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('payload')
                    ->label('Job')
                    ->formatStateUsing(fn (FailedJob $record): string => $record->nomeDoJob())
                    ->limit(60)
                    ->tooltip(fn (FailedJob $record): string => $record->nomeDoJob()),

                TextColumn::make('uuid')
                    ->label('UUID')
                    ->searchable()
                    ->copyable()
                    ->width('18rem'),

                TextColumn::make('connection')
                    ->label('Conexão')
                    ->badge()
                    ->sortable(),

                TextColumn::make('queue')
                    ->label('Fila')
                    ->badge()
                    ->sortable(),

                TextColumn::make('failed_at')
                    ->label('Falhou em')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),

                TextColumn::make('exception')
                    ->label('Erro')
                    ->formatStateUsing(fn (?string $state): string => Str::before($state ?? '', "\n"))
                    ->limit(80)
                    ->tooltip(fn (FailedJob $record): string => Str::before((string) $record->exception, "\n"))
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('connection')
                    ->label('Conexão')
                    ->options(fn (): array => FailedJob::query()
                        ->distinct()
                        ->orderBy('connection')
                        ->pluck('connection', 'connection')
                        ->all()),

                SelectFilter::make('queue')
                    ->label('Fila')
                    ->options(fn (): array => FailedJob::query()
                        ->distinct()
                        ->orderBy('queue')
                        ->pluck('queue', 'queue')
                        ->all()),
            ])
            ->defaultSort('failed_at', 'desc')
            ->recordAction(ViewAction::class)
            ->recordActions([
                ViewAction::make(),
                static::acaoReprocessar(),
                DeleteAction::make(),
            ])
            ->paginated([10, 25, 50, 100])
            ->emptyStateHeading('Nenhum job falhado')
            ->emptyStateDescription('Não há jobs aguardando intervenção na fila de processamento.');
    }

    public static function acaoReprocessar(): Action
    {
        return Action::make('retry')
            ->label('Reprocessar')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Reprocessar job falhado')
            ->modalDescription('O job será recolocado na fila e removido da lista de falhas. Deseja continuar?')
            ->action(function (FailedJob $record): void {
                try {
                    app(FilaOperacionalService::class)->reprocessar($record->uuid);

                    Notification::make()
                        ->title('Job reenviado para a fila.')
                        ->success()
                        ->send();
                } catch (Throwable $exception) {
                    Log::warning('Falha ao reprocessar job falhado.', [
                        'uuid' => $record->uuid,
                        'erro' => $exception->getMessage(),
                    ]);

                    Notification::make()
                        ->title('Não foi possível reprocessar o job.')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function acaoReprocessarTodos(): Action
    {
        return Action::make('retryAll')
            ->label('Reprocessar todos')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Reprocessar todos os jobs falhados')
            ->modalDescription('Todos os jobs falhados serão recolocados na fila e removidos da lista. Deseja continuar?')
            ->visible(fn (): bool => FailedJob::query()->exists())
            ->action(function (): void {
                try {
                    app(FilaOperacionalService::class)->reprocessarTodos();

                    Notification::make()
                        ->title('Jobs falhados reenviados para a fila.')
                        ->success()
                        ->send();
                } catch (Throwable $exception) {
                    Log::warning('Falha ao reprocessar jobs falhados em lote.', [
                        'erro' => $exception->getMessage(),
                    ]);

                    Notification::make()
                        ->title('Não foi possível reprocessar os jobs.')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFailedJobs::route('/'),
            'view' => Pages\ViewFailedJob::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }
}
