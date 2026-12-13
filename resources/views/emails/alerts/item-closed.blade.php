<x-mail::message>
# Item closed at zero balance

**{{ $name }}**{{ $location ? ' at '.$location : '' }} has no units left: all {{ $quantity }} {{ $unit }} were issued. It is closed and hidden from borrowers. Adding stock reopens it.

<x-mail::button :url="$url">Open the item</x-mail::button>

CICT Equipment Borrower
</x-mail::message>
