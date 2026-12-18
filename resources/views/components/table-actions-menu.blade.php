@props([
    'label' => 'Ações',
    'width' => 'w-52',
])

<div
    x-data="{
        open: false,
        top: 0,
        left: 0,
        menuId: $id('actions-menu'),
        positionMenu() {
            const trigger = this.$refs.trigger.getBoundingClientRect();
            const menu = document.getElementById(this.menuId);
            const menuWidth = menu?.offsetWidth || 208;
            const menuHeight = menu?.offsetHeight || 0;
            const topAbove = trigger.top - menuHeight - 6;
            const topBelow = trigger.bottom + 6;
            const spaceBelow = window.innerHeight - trigger.bottom;

            this.left = Math.max(8, Math.min(trigger.right - menuWidth, window.innerWidth - menuWidth - 8));
            this.top = menuHeight > 0 && spaceBelow < menuHeight + 8 && topAbove >= 8
                ? topAbove
                : Math.min(topBelow, Math.max(8, window.innerHeight - menuHeight - 8));
        },
        toggle() {
            if (this.open) {
                this.open = false;
                return;
            }

            const trigger = this.$refs.trigger.getBoundingClientRect();
            this.top = trigger.bottom + 6;
            this.left = Math.max(8, Math.min(trigger.right - 208, window.innerWidth - 208 - 8));
            this.open = true;

            window.setTimeout(() => {
                this.positionMenu();
                const firstItem = document.getElementById(this.menuId)?.querySelector('[role=menuitem]');
                if (firstItem instanceof HTMLElement) {
                    firstItem.focus();
                }
            }, 0);
        },
    }"
    x-on:actions-menu-opened.window="if ($event.detail.source !== $refs.trigger) open = false"
    x-on:click.window="if (!$event.target.closest('[data-actions-menu-root]')) open = false"
    x-on:keydown.escape.window="open = false; $refs.trigger?.focus()"
    x-on:resize.window="open = false"
    x-on:scroll.window="open = false"
    data-actions-menu-root
    class="inline-block text-left"
>
    <button
        type="button"
        x-ref="trigger"
        x-on:click.stop="toggle(); if (open) $dispatch('actions-menu-opened', { source: $refs.trigger })"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-controls="menuId"
        aria-haspopup="menu"
        {{ $attributes->merge([
            'class' => 'inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700',
        ]) }}
    >
        {{ $label }}
        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 10.94l3.71-3.71a.75.75 0 111.06 1.06l-4.24 4.24a.75.75 0 01-1.06 0L5.25 8.29a.75.75 0 01-.02-1.08z" clip-rule="evenodd" />
        </svg>
    </button>

    <template x-teleport="body">
        <div
            x-show="open"
            x-ref="menu"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            :id="menuId"
            :style="`top: ${top}px; left: ${left}px;`"
            x-on:click.stop
            role="menu"
            class="fixed z-50 {{ $width }} rounded-md bg-white shadow-lg ring-1 ring-black/5 dark:bg-gray-700"
        >
            <div class="py-1">
                {{ $slot }}
            </div>
        </div>
    </template>
</div>
