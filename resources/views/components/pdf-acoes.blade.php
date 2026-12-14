@props([
    'visualizar',
    'baixar',
    'titulo',
    'viewer' => 'pdf-viewer',
])

{{--
    Ações de um documento PDF: "Visualizar" abre o <x-pdf-viewer> da página
    sem sair da tela; "Baixar" mantém o download como antes. As URLs ficam em
    data-* para não dependerem de escape de JSON dentro do atributo.
--}}
<div {{ $attributes->merge(['class' => 'flex shrink-0 flex-wrap items-center gap-3 text-sm']) }}>
    <button type="button"
            x-data
            data-viewer="{{ $viewer }}"
            data-src="{{ $visualizar }}"
            data-download="{{ $baixar }}"
            data-titulo="{{ $titulo }}"
            x-on:click="$dispatch('abrir-visualizador-pdf', {
                name: $el.dataset.viewer,
                src: $el.dataset.src,
                download: $el.dataset.download,
                titulo: $el.dataset.titulo,
            })"
            class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-1.5 font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 transition">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
            <path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" />
            <path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd" />
        </svg>
        Visualizar
    </button>
    <a href="{{ $baixar }}"
       class="font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:underline">
        Baixar
    </a>
</div>
