<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('isencao:enviar-lembretes')->hourly();
Schedule::command('professor:enviar-lembretes-aprovacao')->dailyAt('08:00')->timezone('America/Sao_Paulo');
Schedule::command('aceites:sincronizar-abertos')->hourlyAt(5)->timezone('America/Sao_Paulo');
Schedule::command('aceites:expirar')->dailyAt('00:10')->timezone('America/Sao_Paulo');
Schedule::command('aceites:enviar-lembretes')->dailyAt('08:00')->timezone('America/Sao_Paulo');
Schedule::command('pagamentos:reprovar-vencidos')->dailyAt('00:20')->timezone('America/Sao_Paulo');
