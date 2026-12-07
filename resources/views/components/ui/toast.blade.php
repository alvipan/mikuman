<div x-data="{
    show: false,
    message: '',
    type: 'success',
    timeout: null,
    trigger(event) {
        this.message = event.detail.message;
        this.type = event.detail.type || 'success';
        this.show = true;

        clearTimeout(this.timeout);
        this.timeout = setTimeout(() => {
            this.show = false;
        }, 4000);
    }
}" @notify.window="trigger($event)" x-show="show"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-2"
    x-transition:enter-end="translate-y-0 opacity-100 sm:translate-x-0"
    x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0" style="display: none;"
    class="fixed bottom-5 right-5 z-50 flex w-full max-w-sm items-center justify-between gap-3 rounded-xl border p-4 shadow-lg backdrop-blur-md"
    :class="{
        'bg-emerald-50/90 dark:bg-emerald-950/90 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200': type === 'success',
        'bg-rose-50/90 dark:bg-rose-950/90 border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200': type === 'error',
        'bg-amber-50/90 dark:bg-amber-950/90 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200': type === 'warning'
    }">
    <div class="flex items-center gap-3">
        <!-- Icon Success -->
        <template x-if="type === 'success'">
            <flux:icon.check-circle class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" />
        </template>
        <!-- Icon Error -->
        <template x-if="type === 'error'">
            <flux:icon.exclamation-triangle class="size-5 shrink-0 text-rose-600 dark:text-rose-400" />
        </template>
        <!-- Icon Warning -->
        <template x-if="type === 'warning'">
            <flux:icon.exclamation-circle class="size-5 shrink-0 text-amber-600 dark:text-amber-400" />
        </template>

        <span class="text-sm font-medium" x-text="message"></span>
    </div>

    <button @click="show = false" class="text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200">
        <flux:icon.x-mark class="size-4" />
    </button>
</div>
