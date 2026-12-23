{{-- Back to the list, below 1056px, where what is chosen takes the list's place: the arrow at the start of a panel's
     head, where every phone has it, so the title has the rest of the line. The phone's own Back does the same
     (js/opened.js). to: what it leads back to, for a screen reader, as "the schedules"; press: what it does, for Alpine.
     Where the page's own script leads back at once, nothing is missing should the server not answer (data-answers). --}}
<button type="button" class="lv-back" aria-label="Back to {{ $to }}" x-on:click="{{ $press }}" @if (! str_contains($press, '$wire')) data-answers @endif>
    {{ \QuackHost\Livery\Icon::of('arrow-left') }}
</button>
