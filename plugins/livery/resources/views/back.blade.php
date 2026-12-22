{{-- Back to the list, below 1056px, where what is chosen takes the list's place: the arrow at the start of a panel's
     head, where every phone has it, so the title has the rest of the line. The phone's own Back does the same
     (js/opened.js). to: what it leads back to, for a screen reader, as "the schedules"; press: what it does, for Alpine. --}}
<button type="button" class="lv-back" aria-label="Back to {{ $to }}" x-on:click="{{ $press }}">
    {{ \QuackHost\Livery\Icon::of('arrow-left') }}
</button>
