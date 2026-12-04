@props(['code' => null])
@php($message = app(\App\Application\GameGuild\ViewModels\GuildAdmissionMessages::class)->message($code))
@if ($message !== null)
    <p role="status" class="rounded border border-laac-accent-border-muted/50 bg-laac-accent-surface/20 p-3 text-sm text-laac-accent-text">
        {{ $message }}
    </p>
@endif
