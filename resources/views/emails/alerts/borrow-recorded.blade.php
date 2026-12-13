<x-mail::message>
# {{ $issued_only ? 'Items issued to you' : 'Borrow recorded' }}

Hello {{ $name ?? 'there' }}, the CICT office recorded {{ $issued_only ? 'these items as issued to you' : 'this borrow in your name' }}:

@include('emails.alerts._lines')

<x-mail::button :url="$url">View your slip</x-mail::button>

CICT Office
</x-mail::message>
