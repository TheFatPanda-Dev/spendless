<x-emails.layout
    title="{{ $name }} ends {{ $when }}"
    :logo-src="$logoSrc"
    :action-url="$subscriptionsUrl"
    action-text="See subscriptions"
>
    <p style="margin:0 0 12px 0;">Your <strong>{{ $name }}</strong> subscription ends on <strong>{{ $endsOn }}</strong>.</p>
    @if ($detail)
        <p style="margin:0 0 12px 0;">{{ $detail }}</p>
    @endif
    <p style="margin:0;">Renew it before then if you want to keep it, or let it run out. If the end date has changed, update it in SpendLess.</p>
</x-emails.layout>
