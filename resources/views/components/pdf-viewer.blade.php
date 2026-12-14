@props([
    'name' => 'pdf-viewer',
])

{{--
    Visualizador modal de PDF. Escuta o evento global "abrir-visualizador-pdf"
    disparado por <x-pdf-acoes> e carrega o documento em um iframe apenas
    enquanto o modal está aberto (o src é limpo ao fechar para interromper
    o carregamento).
--}}
<div
    x-data="{
        aberto: false,
        src: '',
        download: '',
        titulo: '',
        abrir(detalhe) {
            this.src = detalhe.src ?? '';
            this.download = detalhe.download ?? '';
            this.titulo = detalhe.titulo ?? '';
            this.aberto = true;
            document.body.classList.add('overflow-y-hidden');
            this.$nextTick(() => this.$refs.fechar?.focus());
        },
        fechar() {
            this.aberto = false;
            document.body.classList.remove('overflow-y-hidden');
            this.src = '';
            this.download = '';
            this.titulo = '';
        },
        focusables() {
            const seletor = 'a[href], button:not([disabled]), iframe, [tabindex]:not([tabindex=\'-1\'])';

            return [...this.$el.querySelectorAll(seletor)];
        },
        proximoFocavel() {
            const focaveis = this.focusables();
            const indice = focaveis.indexOf(document.activeElement);

            return focaveis[(indice + 1) % focaveis.length] ?? focaveis[0];
        },
        focavelAnterior() {
            const focaveis = this.focusables();
            const indice = focaveis.indexOf(document.activeElement);

            return focaveis[(indice - 1 + focaveis.length) % focaveis.length] ?? focaveis[0];
        },
    }"
    x-on:abrir-visualizador-pdf.window="if ($event.detail.name === @js($name)) abrir($event.detail)"
    x-on:keydown.escape.window="if (aberto) { $event.preventDefault(); fechar(); }"
    x-on:keydown.tab="if (aberto) { $event.preventDefault(); proximoFocavel().focus(); }"
    x-on:keydown.shift.tab="if (aberto) { $event.preventDefault(); focavelAnterior().focus(); }"
    x-show="aberto"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0"
    role="dialog"
    aria-modal="true"
    :aria-label="titulo !== '' ? titulo : @js('Visualizador de documento PDF')"
    style="display: none;"
>
    <div
        class="fixed inset-0 transform transition-all"
        x-show="aberto"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-on:click="fechar()"
    >
        <div class="absolute inset-0 bg-gray-500 dark:bg-gray-900 opacity-75"></div>
    </div>

    <div
        x-show="aberto"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        class="relative z-10 mx-auto flex h-[85vh] w-full max-w-5xl flex-col overflow-hidden rounded-lg bg-white shadow-xl dark:bg-gray-800"
    >
        <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3 dark:border-gray-700">
            <h3 class="min-w-0 truncate text-base font-semibold text-gray-800 dark:text-gray-100" x-text="titulo"></h3>
            <div class="flex shrink-0 items-center gap-2 text-sm">
                <a x-show="src !== ''"
                   x-bind:href="src"
                   target="_blank"
                   rel="noopener"
                   class="rounded-md border border-gray-300 dark:border-gray-600 px-3 py-1.5 font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                    Abrir em nova aba
                </a>
                <a x-show="download !== ''"
                   x-bind:href="download"
                   class="rounded-md bg-blue-600 px-3 py-1.5 font-semibold text-white hover:bg-blue-700">
                    Baixar
                </a>
                <button type="button"
                        x-on:click="fechar()"
                        x-ref="fechar"
                        class="rounded-md border border-gray-300 dark:border-gray-600 px-3 py-1.5 font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900">
                    Fechar
                </button>
            </div>
        </div>

        <div class="min-h-0 flex-1 bg-gray-100 dark:bg-gray-900">
            <template x-if="src !== ''">
                <iframe x-bind:src="src"
                        class="h-full w-full"
                        title="Visualização do documento PDF"></iframe>
            </template>
        </div>
    </div>
</div>
