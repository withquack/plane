{{-- That a newer version of the server's game is out, at its log's foot (Livewire\Behind), as the drawing's: whom it keeps
     out, what becomes of it, and its owner's two answers. It is there before it speaks, so that it is read aloud as it does.
     From 1056px the buttons stand beside the words, and on anything narrower under them; the quiet one's words start, or end,
     where the line's own do (screens.css, .lv-log-foot). --}}
<div role="status">
    @if ($looks)
        <span wire:key="behind-looks" wire:poll.3s="weigh" hidden></span>
    @endif
    @if ($newer)
        @if ($asks)
            <span wire:key="behind-count" wire:init="count" hidden></span>
        @endif
        <div class="lv-log-foot">
            <div>
                <p>{{ $newer->says }}</p>
                <p class="lv-secondary">
                    @if ($wrong = $fault !== '' ? $fault : $newer->failed)
                        <span class="lv-wrong" @if ($fault !== '') role="alert" @endif>{{ $wrong }}</span>
                    @endif
                    {{ $newer->then }}
                </p>
            </div>
            @if ($newer->act !== null || $newer->stay !== null)
                <div class="lv-log-acts">
                    @if ($newer->act !== null)
                        <button type="button" @class(['lv-btn lv-btn-sm', $main ? 'lv-btn-main' : 'lv-btn-second']) @if ($busy) aria-disabled="true" @endif wire:click="press('update')" wire:loading.attr="aria-disabled" wire:key="behind-update">{{ $newer->act }}</button>
                    @endif
                    @if ($newer->stay !== null)
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="press('stay')" wire:loading.attr="aria-disabled" wire:key="behind-stay">{{ $newer->stay }}</button>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
