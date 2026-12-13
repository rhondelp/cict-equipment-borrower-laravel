<x-mail::message>
# New borrow request

**{{ $borrower }}** ({{ $role }}) asked for:

@include('emails.alerts._lines')

@if ($purpose)
**Purpose:** {{ $purpose }}
@endif
@if ($batch)

Request {{ $batch }}
@endif

<x-mail::button :url="$url">Review requests</x-mail::button>

CICT Office
</x-mail::message>
