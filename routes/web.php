<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisciplinaOfertadaController;
use App\Http\Controllers\InscricaoAceiteController;
use App\Http\Controllers\InscricaoAcompanhamentoController;
use App\Http\Controllers\InscricaoAdminController;
use App\Http\Controllers\InscricaoController;
use App\Http\Controllers\InscricaoPagamentoController;
use App\Http\Controllers\InscricaoProfessorController;
use App\Http\Controllers\PeriodoController;
use App\Http\Controllers\SecretariaAceiteController;
use App\Http\Controllers\SecretariaPagamentoController;
use App\Http\Controllers\SolicitacaoIsencaoAdminController;
use App\Http\Controllers\SolicitacaoIsencaoController;
use App\Http\Controllers\WspixWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [InscricaoController::class, 'home'])->name('home');
Route::post('/inscricao/etapa-1', [InscricaoController::class, 'storeEtapa1'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.etapa1');
Route::post('/inscricao/etapa-2', [InscricaoController::class, 'storeEtapa2'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.etapa2');
Route::post('/inscricao/etapa-3', [InscricaoController::class, 'storeEtapa3'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.etapa3');
Route::post('/inscricao/reiniciar', [InscricaoController::class, 'reiniciar'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.reiniciar');
Route::get('/inscricao/{inscricao}/acompanhar', [InscricaoAcompanhamentoController::class, 'show'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.acompanhar');
Route::get('/inscricao/{inscricao}/retomar', [InscricaoAcompanhamentoController::class, 'retomar'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.acompanhar.retomar');
Route::get('/inscricao/pagamento', [InscricaoPagamentoController::class, 'show'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.pagamento');
Route::get('/inscricao/pagamento/assinada/{inscricao}', [InscricaoPagamentoController::class, 'showAssinada'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.pagamento.assinada');
Route::post('/inscricao/pagamento/gerar', [InscricaoPagamentoController::class, 'gerar'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.pagamento.gerar');
Route::post('/inscricao/pagamento/verificar', [InscricaoPagamentoController::class, 'verificar'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.pagamento.verificar');
Route::get('/inscricao/isencao', [SolicitacaoIsencaoController::class, 'show'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.isencao.show');
Route::get('/inscricao/isencao/assinada/{inscricao}', [SolicitacaoIsencaoController::class, 'showAssinada'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.isencao.assinada');
Route::get('/inscricao/isencao/editar', [SolicitacaoIsencaoController::class, 'edit'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.isencao.edit');
Route::post('/inscricao/isencao', [SolicitacaoIsencaoController::class, 'store'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.isencao.store');
Route::put('/inscricao/isencao', [SolicitacaoIsencaoController::class, 'update'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.isencao.update');
Route::post('/inscricao/isencao/cancelar', [SolicitacaoIsencaoController::class, 'cancelar'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.isencao.cancelar');
Route::get('/inscricao/isencao/documento/{documento}', [SolicitacaoIsencaoController::class, 'documento'])
    ->middleware('throttle:candidato-publico')
    ->name('inscricao.isencao.documento');
Route::get('/inscricao/isencao/documento/assinado/{documento}', [SolicitacaoIsencaoController::class, 'documentoAssinado'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.isencao.documento.assinado');
Route::get('/inscricao/{inscricao}/aceite', [InscricaoAceiteController::class, 'show'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.aceite.show');
Route::post('/inscricao/{inscricao}/aceite', [InscricaoAceiteController::class, 'store'])
    ->middleware(['signed', 'throttle:candidato-publico'])
    ->name('inscricao.aceite.store');
Route::get('/inscricao/pagamento/{slot}', [InscricaoPagamentoController::class, 'redirectLegado'])
    ->whereIn('slot', ['obrigatoria', 'opcional_1', 'opcional_2'])
    ->middleware('throttle:candidato-publico');
Route::post('/webhooks/wspix', WspixWebhookController::class)->name('webhooks.wspix');

Route::view('welcome', 'welcome')->name('welcome');

Route::get('dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';

Route::middleware(['auth', 'verified', 'role.any:Admin,Secretario'])->group(function (): void {
    Route::view('/secretaria', 'secretaria.index')->name('secretaria');

    Route::get('/secretaria/aceites', [SecretariaAceiteController::class, 'index'])
        ->name('secretaria.aceites.index');
    Route::post('/secretaria/aceites/reprocessar-envios', [SecretariaAceiteController::class, 'reprocessar'])
        ->middleware('admin')
        ->name('secretaria.aceites.reprocessar');
    Route::post('/secretaria/aceites/sincronizar', [SecretariaAceiteController::class, 'reprocessar'])
        ->middleware('admin')
        ->name('secretaria.aceites.sincronizar');
    Route::post('/secretaria/aceites/reenviar-em-lote', [SecretariaAceiteController::class, 'reenviarEmLote'])
        ->name('secretaria.aceites.reenviar-lote');
    Route::post('/secretaria/aceites/reabrir-em-lote', [SecretariaAceiteController::class, 'reabrirEmLote'])
        ->name('secretaria.aceites.reabrir-lote');
    Route::get('/secretaria/aceites/relatorio', [SecretariaAceiteController::class, 'relatorio'])
        ->name('secretaria.aceites.relatorio');
    Route::post('/secretaria/aceites/{aceite}/reenviar', [SecretariaAceiteController::class, 'reenviar'])
        ->name('secretaria.aceites.reenviar');
    Route::post('/secretaria/aceites/{aceite}/reabrir', [SecretariaAceiteController::class, 'reabrir'])
        ->middleware('admin')
        ->name('secretaria.aceites.reabrir');
    Route::post('/secretaria/aceites/{aceite}/cancelar', [SecretariaAceiteController::class, 'cancelar'])
        ->middleware('admin')
        ->name('secretaria.aceites.cancelar');

    Route::get('/secretaria/pagamentos', [SecretariaPagamentoController::class, 'index'])
        ->name('secretaria.pagamentos.index');
    Route::get('/secretaria/pagamentos/relatorio', [SecretariaPagamentoController::class, 'relatorio'])
        ->name('secretaria.pagamentos.relatorio');
    Route::post('/secretaria/pagamentos/{inscricao}/consultar', [SecretariaPagamentoController::class, 'consultar'])
        ->name('secretaria.pagamentos.consultar');
    Route::post('/secretaria/pagamentos/{inscricao}/confirmar', [SecretariaPagamentoController::class, 'confirmar'])
        ->name('secretaria.pagamentos.confirmar');

    Route::resource('periodo', PeriodoController::class);
    Route::post('/periodo/confirmar', [PeriodoController::class, 'confirmar'])
        ->name('periodo.confirmar');
    Route::post('/periodo/salvar', [PeriodoController::class, 'salvar'])
        ->name('periodo.salvar');
    Route::post('/periodo/{periodo}/sincronizar', [PeriodoController::class, 'sincronizar'])
        ->name('periodo.sincronizar');

    Route::resource('disciplina-ofertada', DisciplinaOfertadaController::class);
    Route::post('/disciplina-ofertada/{disciplina_ofertada}/atribuir-docente', [DisciplinaOfertadaController::class, 'atribuirDocente'])
        ->name('disciplina-ofertada.atribuir-docente');

    Route::get('/inscricoes', [InscricaoAdminController::class, 'index'])->name('inscricoes.index');
    Route::get('/inscricoes/relatorio', [InscricaoAdminController::class, 'relatorio'])
        ->name('inscricoes.relatorio');
    Route::post('/inscricoes/aprovar-bloco-secretaria', [InscricaoAdminController::class, 'aprovarEmBlocoSecretaria'])
        ->name('inscricoes.aprovar-bloco-secretaria');
    Route::get('/inscricoes/{inscricao}/arquivo/{campo}', [InscricaoAdminController::class, 'download'])
        ->where('campo', '[a-zA-Z0-9_]+')
        ->name('inscricoes.download');
    Route::get('/inscricoes/{inscricao}/arquivo/{campo}/visualizar', [InscricaoAdminController::class, 'visualizar'])
        ->where('campo', '[a-zA-Z0-9_]+')
        ->name('inscricoes.arquivo.visualizar');
    Route::get('/inscricoes/{inscricao}', [InscricaoAdminController::class, 'show'])->name('inscricoes.show');
    Route::post('/inscricoes/{inscricao}/aprovar-secretaria', [InscricaoAdminController::class, 'aprovarDisciplinaSecretaria'])
        ->name('inscricoes.aprovar-secretaria');
    Route::post('/inscricoes/{inscricao}/reprovar-secretaria', [InscricaoAdminController::class, 'reprovarDisciplinaSecretaria'])
        ->name('inscricoes.reprovar-secretaria');

    Route::post('/inscricoes/{inscricao}/isencao/decidir', [SolicitacaoIsencaoAdminController::class, 'decidir'])
        ->name('inscricoes.isencao.decidir');
    Route::post('/inscricoes/{inscricao}/isencao/estender', [SolicitacaoIsencaoAdminController::class, 'estender'])
        ->name('inscricoes.isencao.estender');
    Route::get('/inscricoes/{inscricao}/isencao/documento/{documento}', [SolicitacaoIsencaoAdminController::class, 'documento'])
        ->name('inscricoes.isencao.documento');
    Route::get('/inscricoes/{inscricao}/isencao/documento/{documento}/visualizar', [SolicitacaoIsencaoAdminController::class, 'visualizarDocumento'])
        ->name('inscricoes.isencao.documento.visualizar');

});

Route::middleware(['auth', 'verified', 'role.any:Admin,Professor'])->group(function (): void {
    Route::view('/professor', 'professor.index')->name('professor');

    Route::get('/professor/inscricoes', [InscricaoProfessorController::class, 'index'])->name('professor.inscricoes.index');
    Route::get('/professor/inscricoes/{inscricao}/arquivo/{campo}', [InscricaoProfessorController::class, 'download'])
        ->where('campo', '[a-zA-Z0-9_]+')
        ->name('professor.inscricoes.download');
    Route::get('/professor/inscricoes/{inscricao}/arquivo/{campo}/visualizar', [InscricaoProfessorController::class, 'visualizar'])
        ->where('campo', '[a-zA-Z0-9_]+')
        ->name('professor.inscricoes.arquivo.visualizar');
    Route::get('/professor/inscricoes/{inscricao}', [InscricaoProfessorController::class, 'show'])->name('professor.inscricoes.show');
    Route::post('/professor/inscricoes/{inscricao}/aprovar', [InscricaoProfessorController::class, 'aprovarDisciplinaProfessor'])
        ->name('professor.inscricoes.aprovar');
    Route::post('/professor/inscricoes/{inscricao}/reprovar', [InscricaoProfessorController::class, 'reprovarDisciplinaProfessor'])
        ->name('professor.inscricoes.reprovar');
});
