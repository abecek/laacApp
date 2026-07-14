<section class="mx-auto max-w-xl">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Recovery',
        'title' => 'Change Email With Recovery Key',
        'description' => 'Use your recovery key to set a new account email address.',
    ])

    <div class="rounded border border-stone-700 bg-stone-900/80 p-5">
        <livewire:public.auth.recovery-key-email-change-form />
    </div>
</section>
