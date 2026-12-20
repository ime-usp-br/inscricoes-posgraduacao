<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SystemLogs;
use App\Filament\Resources\AuditResource;
use App\Filament\Resources\EmailLogResource;
use App\Filament\Resources\FailedJobResource;
use App\Filament\Resources\Permissions\PermissionResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Services\FilaOperacionalService;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Number;

class NavigationCardsWidget extends Widget
{
    protected string $view = 'filament.widgets.navigation-cards-widget';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<int, array{title: string, description: string, icon: string, url: string, color: string, stats: int|string}>
     */
    public function getNavigationCards(): array
    {
        $resumoFila = app(FilaOperacionalService::class)->resumo();

        return [
            [
                'title' => 'Usuários',
                'description' => 'Gerenciar usuários do sistema',
                'icon' => 'heroicon-o-users',
                'url' => UserResource::getUrl('index'),
                'color' => 'primary',
                'stats' => \App\Models\User::count(),
            ],
            [
                'title' => 'Perfis',
                'description' => 'Gerenciar perfis e permissões',
                'icon' => 'heroicon-o-shield-check',
                'url' => RoleResource::getUrl('index'),
                'color' => 'success',
                'stats' => \Spatie\Permission\Models\Role::count(),
            ],
            [
                'title' => 'Permissões',
                'description' => 'Gerenciar permissões do sistema',
                'icon' => 'heroicon-o-key',
                'url' => PermissionResource::getUrl('index'),
                'color' => 'warning',
                'stats' => \Spatie\Permission\Models\Permission::count(),
            ],
            [
                'title' => 'Logs de Auditoria',
                'description' => 'Visualizar histórico de alterações',
                'icon' => 'heroicon-o-document-text',
                'url' => AuditResource::getUrl('index'),
                'color' => 'info',
                'stats' => \OwenIt\Auditing\Models\Audit::count(),
            ],
            [
                'title' => 'Logs de Emails',
                'description' => 'Visualizar histórico de envios de email',
                'icon' => 'heroicon-o-envelope',
                'url' => EmailLogResource::getUrl('index'),
                'color' => 'gray',
                'stats' => \App\Models\EmailLog::count(),
            ],
            [
                'title' => 'Jobs Falhados',
                'description' => 'Reprocessar ou excluir jobs com falha. Jobs aguardando processamento: '.$resumoFila['pendentes'].'.',
                'icon' => 'heroicon-o-exclamation-triangle',
                'url' => FailedJobResource::getUrl('index'),
                'color' => $resumoFila['falhas'] > 0 ? 'danger' : 'gray',
                'stats' => $resumoFila['falhas'],
            ],
            [
                'title' => 'Logs do Sistema',
                'description' => 'Visualizar arquivo de log da aplicação',
                'icon' => 'heroicon-o-bug-ant',
                'url' => SystemLogs::getUrl(),
                'color' => 'gray',
                'stats' => File::exists(storage_path('logs/laravel.log'))
                    ? Number::fileSize(File::size(storage_path('logs/laravel.log')), precision: 1)
                    : 'Ver Logs',
            ],
        ];
    }
}
