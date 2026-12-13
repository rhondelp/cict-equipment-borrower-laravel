<x-mail::message>
# Your request was declined

Hello {{ $name ?? 'there' }}, your request for these items was declined:

@include('emails.alerts._lines')

**Reason:** {{ $reason }}

<x-mail::button :url="$url">Open your dashboard</x-mail::button>

CICT Office
</x-mail::message>
