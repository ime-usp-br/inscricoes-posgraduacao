<?php

namespace Tests\Unit\Filament\Pages;

use App\Filament\Pages\SystemLogs;
use App\Services\LaravelLogParser;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Tests\TestCase;

class SystemLogsTest extends TestCase
{
    public function test_records_preserves_filter_search_sort_and_pagination_behavior(): void
    {
        $this->app->instance(LaravelLogParser::class, new class extends LaravelLogParser
        {
            public function parse(): Collection
            {
                return collect([
                    [
                        'key' => 0,
                        'datetime' => '2026-06-19 10:00:02',
                        'environment' => 'local',
                        'level' => 'INFO',
                        'message' => 'Alpha needle',
                        'preview' => 'Alpha needle',
                        'body' => '[2026-06-19 10:00:02] local.INFO: Alpha needle',
                    ],
                    [
                        'key' => 1,
                        'datetime' => '2026-06-19 10:00:00',
                        'environment' => 'local',
                        'level' => 'ERROR',
                        'message' => 'Beta',
                        'preview' => 'Beta',
                        'body' => '[2026-06-19 10:00:00] local.ERROR: Beta',
                    ],
                    [
                        'key' => 2,
                        'datetime' => '2026-06-19 10:00:01',
                        'environment' => 'local',
                        'level' => 'ERROR',
                        'message' => 'Gamma NEEDLE',
                        'preview' => 'Gamma NEEDLE',
                        'body' => '[2026-06-19 10:00:01] local.ERROR: Gamma NEEDLE',
                    ],
                ]);
            }
        });

        $page = new SystemLogs;
        $dataSource = $page->table(Table::make($page))->getDataSource();

        $this->assertNotNull($dataSource);

        $records = fn (
            ?string $search = null,
            ?string $sortColumn = null,
            ?string $sortDirection = null,
            array $filters = [],
            int $page = 1,
            int $recordsPerPage = 25,
        ): LengthAwarePaginator => $dataSource(
            search: $search,
            sortColumn: $sortColumn,
            sortDirection: $sortDirection,
            filters: $filters,
            page: $page,
            recordsPerPage: $recordsPerPage,
        );

        $keys = fn (LengthAwarePaginator $paginator): array => $paginator->getCollection()->keys()->all();

        $this->assertSame([2], $keys($records(
            search: 'needle',
            filters: ['level' => ['value' => 'ERROR']],
        )));
        $this->assertSame([1, 2, 0], $keys($records(sortColumn: 'datetime', sortDirection: 'asc')));
        $this->assertSame([0, 2, 1], $keys($records(sortColumn: 'datetime', sortDirection: 'desc')));
        $this->assertSame([0, 1, 2], $keys($records(filters: ['level' => null])));

        $secondPage = $records(sortColumn: 'datetime', sortDirection: 'desc', page: 2, recordsPerPage: 1);

        $this->assertSame([2], $keys($secondPage));
        $this->assertSame(3, $secondPage->total());
    }
}
