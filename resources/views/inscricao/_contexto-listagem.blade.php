{{--
    Propaga os filtros e a página da listagem pelos POSTs do detalhe,
    para que o redirecionamento de volta conserve o contexto da lista.
--}}
@php
    $valoresContexto = request()->only(['q', 'periodo_id', 'disciplina_id', 'aprovacao', 'pagamento', 'page']);
@endphp

@foreach ($valoresContexto as $chaveContexto => $valorContexto)
    @if (is_string($valorContexto) || is_numeric($valorContexto))
        <input type="hidden" name="{{ $chaveContexto }}" value="{{ $valorContexto }}">
    @endif
@endforeach
