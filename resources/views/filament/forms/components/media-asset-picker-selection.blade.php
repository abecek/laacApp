<div
    x-show="selected"
    x-cloak
    class="flex items-center gap-3 rounded-xl border border-primary-300 bg-primary-50 p-3 dark:border-primary-700 dark:bg-primary-950/40"
>
    <template x-if="selected?.thumbnail_url">
        <img
            x-bind:src="selected.thumbnail_url"
            x-bind:alt="selected.label"
            class="size-12 shrink-0 rounded-lg object-cover ring-1 ring-gray-950/10 dark:ring-white/10"
        />
    </template>
    <div class="min-w-0 flex-1">
        <p class="text-xs font-medium text-primary-700 dark:text-primary-300">Selected image</p>
        <p class="truncate text-sm font-semibold text-gray-950 dark:text-white" x-text="selected?.label"></p>
    </div>
    <button
        type="button"
        x-on:click="clearSelection"
        @disabled(! $canEdit)
        class="fi-btn fi-size-sm fi-color-gray"
        aria-label="Clear selected Media Library image"
    >
        Clear
    </button>
</div>
