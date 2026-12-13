<x-mail::message>
# Low balance

**{{ $name }}**{{ $location ? ' at '.$location : '' }} is down to {{ $available }} {{ $unit }} available (of {{ $quantity }}). The alert is set at {{ $threshold }} or fewer.

You will not get this alert again until it rises above {{ $threshold }}.

<x-mail::button :url="$url">Open the item</x-mail::button>

CICT Equipment Borrower
</x-mail::message>
