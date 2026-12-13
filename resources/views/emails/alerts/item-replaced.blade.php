<x-mail::message>
# Item replaced

@if ($whole)
**{{ $old }}** was replaced by **{{ $new }}**{{ $location ? ' at '.$location : '' }}. The old record keeps its history.
@else
{{ $units }} {{ $unit }} of **{{ $old }}** {{ $units === 1 ? 'was' : 'were' }} replaced by **{{ $new }}**{{ $location ? ' at '.$location : '' }}. {{ $remaining }} {{ $unit }} remain on the old record.
@endif

**Reason:** {{ $reason }}

<x-mail::button :url="$url">Open the new record</x-mail::button>

CICT Equipment Borrower
</x-mail::message>
