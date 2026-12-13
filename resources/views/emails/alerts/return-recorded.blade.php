<x-mail::message>
# Return recorded

Hello {{ $name ?? 'there' }}, the CICT office checked these items back in:

@include('emails.alerts._lines')

<x-mail::button :url="$url">Open your dashboard</x-mail::button>

CICT Office
</x-mail::message>
