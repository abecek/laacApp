@php
    /** @var \App\Application\GameBan\Data\AccountGameBanData|null $ban */
@endphp

<section class="@container min-w-0 space-y-8">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'), 'title' => __('My Account'), 'description' => null,
    ])

    <article aria-labelledby="account-ban-title"
        class="min-w-0 overflow-hidden rounded-lg border border-laac-border bg-laac-surface/80">
        <header class="border-b border-laac-border bg-linear-to-br from-laac-raised/80 to-laac-surface p-5 @sm:p-6">
            <div class="flex flex-col items-start gap-4 @sm:flex-row @sm:gap-5">
                <div class="grid size-11 shrink-0 place-items-center rounded-lg border border-laac-game-ban-border/30
                    bg-laac-game-ban-surface/40 text-laac-game-ban-icon" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3 19 6v5c0 4.2-2.8 7.6-7 10-4.2-2.4-7-5.8-7-10V6l7-3Z" />
                        <path d="m9.5 9.5 5 5m0-5-5 5" />
                    </svg>
                </div>
                <div class="min-w-0 space-y-3">
                    <h2 id="account-ban-title" class="text-xl leading-snug font-semibold text-laac-heading">
                        {{ __('Your account is banned') }}
                    </h2>
                    <p class="max-w-prose text-sm leading-7 text-laac-body">
                        {{ __('You can view your ban details and log out. Account management is disabled.') }}
                    </p>
                </div>
            </div>
        </header>
        <div class="space-y-6 p-5 @sm:p-6">
            @if ($ban !== null)
                @if ($ban->verificationOverdue)
                    <p role="status" class="rounded border border-laac-accent-border/30 bg-laac-accent-surface/30
                        p-4 text-sm leading-6 text-laac-accent-text">
                        {{ __(
                            'Last confirmed ban details. Verification is pending; access remains restricted.'
                        ) }}
                    </p>
                @endif
                <dl class="grid min-w-0 gap-x-6 gap-y-5 text-sm @sm:grid-cols-2">
                    <div class="min-w-0 rounded border border-laac-border/80 bg-laac-canvas/40 p-4 @sm:col-span-2">
                        <dt class="text-xs font-semibold tracking-wide text-laac-accent uppercase">
                            {{ __('Ban reason') }}
                        </dt>
                        <dd class="mt-3 whitespace-pre-wrap wrap-anywhere leading-7 text-laac-text"
                        >{{ $ban->reason ?? __('Unavailable') }}</dd>
                    </div>
                    <div class="min-w-0 border-b border-laac-border/60 pb-4">
                        <dt class="font-medium text-laac-muted">{{ __('Banned by') }}</dt>
                        <dd class="mt-2 wrap-anywhere leading-6 text-laac-text">
                            {{ $ban->moderatorName ?? __('Unavailable') }}
                        </dd>
                    </div>
                    <div class="min-w-0 border-b border-laac-border/60 pb-4">
                        <dt class="font-medium text-laac-muted">{{ __('Banned at') }}</dt>
                        <dd class="mt-2 wrap-anywhere leading-6 text-laac-text">
                            {{ $ban->bannedAt ?? __('Unavailable') }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="font-medium text-laac-muted">{{ __('Ban expires') }}</dt>
                        <dd class="mt-2 wrap-anywhere leading-6 font-semibold text-laac-danger-text">
                            {{ $ban->permanent ? __('Permanent') : ($ban->expiresAt ?? __('Unavailable')) }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="font-medium text-laac-muted">{{ __('Last verified') }}</dt>
                        <dd class="mt-2 wrap-anywhere leading-6 text-laac-text">
                            {{ $ban->observedAt ?? __('Unavailable') }}
                        </dd>
                    </div>
                </dl>
            @else
                <p class="text-sm leading-7 text-laac-body">{{ __('Ban details are awaiting verification.') }}</p>
            @endif
        </div>
        <footer class="border-t border-laac-border bg-laac-canvas/25 p-5 @sm:p-6">
            <form method="POST" action="{{ public_route('logout') }}" class="flex @sm:justify-end">
                @csrf
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded
                    border border-laac-accent-border/50 bg-laac-accent-surface/30 px-5 py-2.5 text-sm font-semibold text-laac-accent-text
                    transition hover:border-laac-accent hover:bg-laac-accent-strong/10 focus-visible:outline-2
                    focus-visible:outline-offset-4 focus-visible:outline-laac-accent @sm:w-auto">
                    {{ __('Logout') }}
                </button>
            </form>
        </footer>
    </article>
</section>
