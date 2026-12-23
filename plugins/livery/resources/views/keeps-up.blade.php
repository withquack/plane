{{-- That the server can't keep up, at its log's foot (Livewire\KeepsUp), as the drawing's: that, then what takes the most of
     its ticks, and what is done about it. It is there before it speaks, so that it is read aloud as it does. --}}
<div role="status" @if ($slow) data-slow @endif>
    @if ($slow)
        <div class="lv-log-foot lv-slow">
            <div>
                <p>{{ $slow->says }}</p>
                @if ($fault !== '')
                    <p class="lv-wrong" role="alert">{{ $fault }}</p>
                @else
                    <p class="lv-secondary">{{ $slow->why }}</p>
                @endif
            </div>
            @if ($slow->href)
                <a href="{{ $slow->href }}" class="lv-btn lv-btn-sm lv-btn-main">{{ $slow->act }}</a>
            @elseif ($slow->act)
                <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" wire:click="press" wire:loading.attr="aria-disabled">{{ $slow->act }}</button>
            @endif
        </div>
    @endif
</div>
