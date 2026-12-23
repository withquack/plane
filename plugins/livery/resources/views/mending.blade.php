{{-- Where commands went at the foot of the log of a server that is down (Livewire\Mending), as the drawing's: what puts it
     right, with what the press goes by before it, or else who can, or why nothing here does. The cause is on the part
     itself, for the log to say, or before the rest here where the log doesn't. One that has never run says here as well
     what its first start accepts (Eula). --}}
@php
    use Illuminate\Support\HtmlString;

    // Its words may lead to a guide.
    $why = new HtmlString($fix ? trim(($fix->logged ? '' : e("$fix->cause ")) . e($fix->why)) : '');
    $eula = $accepts ? new HtmlString(' Starting it the first time accepts the <a href="' . \QuackHost\Livery\Eula::URL . '" class="lv-link">Minecraft EULA</a>.') : '';
@endphp
<div class="lv-mending" data-of="{{ $fix?->of }}" data-cause="{{ $fix?->logged ? $fix->cause : '' }}">
    @if ($act)
        <div @class(['lv-mend', 'lv-mend-short' => $fix?->short && $fault === ''])>
            @if ($fault !== '')
                <p class="lv-wrong" role="alert">{{ $fault }}</p>
            @elseif ($why->isNotEmpty())
                <p>{{ $why }}{{ $eula }}</p>
            @endif
            <span class="lv-buttons">
                @if ($fix?->href)
                    <a href="{{ $fix->href }}" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main">{{ $act }}</a>
                @else
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" wire:click="go" wire:loading.attr="aria-disabled" @if ($going) aria-disabled="true" @endif>{{ $act }}</button>
                @endif
                @if ($or && isset($fix?->or[1]))
                    <a href="{{ $fix->or[1] }}" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-quiet">{{ $or }}</a>
                @elseif ($or)
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-quiet" wire:click="go(true)" wire:loading.attr="aria-disabled">{{ $or }}</button>
                @endif
            </span>
        </div>
    @else
        <p>{{ $looking ? 'The server crashed. QuackPlane is looking for why.' : ($why->isNotEmpty() ? $why : $else) }}{{ $eula }}</p>
    @endif

    {{-- An element of its own, as Livewire only pauses a poll taken off one. --}}
    @if ($looking && $looks)
        <span wire:key="again" wire:poll.2s="look" hidden></span>
    @elseif ($looking)
        <span wire:key="first" wire:init="look" hidden></span>
    @endif
</div>
