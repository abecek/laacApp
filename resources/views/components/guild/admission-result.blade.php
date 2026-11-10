@props(['code' => null])
@php($message = app(\App\Application\GameGuild\GuildAdmissionMessages::class)->message($code))
@if ($message !== null)
    <p role="status" class="rounded border border-amber-700/50 bg-amber-950/20 p-3 text-sm text-amber-200">
        {{ $message }}
    </p>
@endif
