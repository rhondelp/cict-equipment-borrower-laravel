<x-mail::message>
# Damaged or lost on return

{{ $borrower }} returned items that need follow-up:

@include('emails.alerts._lines')

<x-mail::button :url="$url">Open Return Logs</x-mail::button>

CICT Equipment Borrower
</x-mail::message>
