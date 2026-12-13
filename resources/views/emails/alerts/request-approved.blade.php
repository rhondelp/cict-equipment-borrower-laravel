<x-mail::message>
# Your request was approved

Hello {{ $name ?? 'there' }}, your request was approved. Collect your items at the CICT equipment room.

@include('emails.alerts._lines')

<x-mail::button :url="$url">View your slip</x-mail::button>

CICT Office
</x-mail::message>
