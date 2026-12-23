{{-- Why a server that runs again had crashed, at its log's foot (Livewire\Recovered), as the drawing's: in the words a server
     that stays down has in its log, then what helps. While it can't keep up again, and had crashed of that, only that is said,
     with its press (keeps-up.blade.php, screens.css). The part itself has the lines for the log, which puts them where the crash
     is in it. --}}
<div class="lv-recovered" data-at="{{ $had?->at->getTimestampMs() }}" data-line="{{ $had?->line() }}" data-why="{{ $had?->cause }}" data-whole="{{ $had?->whole() }}" @if ($had?->slow) data-slow @endif>
    @if ($runs && $had?->cause)
        <div class="lv-log-foot">
            <div>
                <p class="lv-secondary">{{ $had->cause }} {{ $had->then }}</p>
            </div>
        </div>
    @endif

    {{-- An element of its own, as Livewire only pauses a poll taken off one. --}}
    @if ($looking && $looks)
        <span wire:key="again" wire:poll.2s="look" hidden></span>
    @elseif ($looking)
        <span wire:key="first" wire:init="look" hidden></span>
    @endif
</div>
