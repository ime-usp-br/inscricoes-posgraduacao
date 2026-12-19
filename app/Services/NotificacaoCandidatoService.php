<?php

namespace App\Services;

use App\Models\Inscricao;
use App\Notifications\AnaliseInscricaoAtualizadaNotification;
use App\Notifications\InscricaoEnviadaNotification;
use App\Notifications\PagamentoConfirmadoNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class NotificacaoCandidatoService
{
    public function inscricaoEnviada(Inscricao $inscricao): bool
    {
        return $this->enviar($inscricao, new InscricaoEnviadaNotification($inscricao));
    }

    public function pagamentoConfirmado(Inscricao $inscricao): bool
    {
        return $this->enviar($inscricao, new PagamentoConfirmadoNotification($inscricao));
    }

    public function analiseAtualizada(Inscricao $inscricao): bool
    {
        return $this->enviar($inscricao, new AnaliseInscricaoAtualizadaNotification($inscricao));
    }

    private function enviar(Inscricao $inscricao, Notification $notification): bool
    {
        if (! (bool) config('notificacoes.habilitado', true)) {
            return false;
        }

        if (blank($inscricao->email)) {
            return false;
        }

        NotificationFacade::send($inscricao, $notification);

        return true;
    }
}
