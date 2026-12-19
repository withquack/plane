{{-- Back to the list, below 1056px, where what is chosen takes the list's place: the arrow at the start of a panel's
     head, where every phone has it, so the title has the rest of the line. The phone's own Back does the same
     (js/opened.js). to: what it leads back to, for a screen reader, as "the schedules"; press: what it does, for Alpine. --}}
<button type="button" class="lv-back" aria-label="Back to {{ $to }}" x-on:click="{{ $press }}">
    <svg viewBox="0 0 20 20" width="20" height="20" shape-rendering="crispEdges" fill="currentColor" aria-hidden="true"><path d="M1 9h18v2H1zM15 7h2v2h-2zM13 5h2v2h-2zM11 3h2v2h-2zM15 11h2v2h-2zM13 13h2v2h-2zM11 15h2v2h-2z"/></svg>
</button>
