{{-- How many have come to a list by themselves since it was arranged, in its panel's head, and Show, which has them in it, as
     the drawing's (drawings/plane, components/came.astro): Activity on Staff, and the lists on Backups. A row that came at the
     top by itself would push every other down, under a finger that is on its way to one, and whoever reads would lose their
     line. So the list stays as it was arranged, until that is pressed or its reader's own press brings a row in.

     $of is how many, an expression; $show the page's own method that arranges it anew and gives the title the focus the
     button had; and $to the list, for a screen reader, which reads the number by itself: "Activity". Under 352px the head has
     no room for both beside its title, and how many is what is pressed. --}}
@props(['of', 'show', 'to'])
<span {{ $attributes->class('lv-came') }}>
    <span role="status"><span x-text="{{ $of }} ? {{ $of }} + ' new' : ''"></span><span class="fi-sr-only" x-text="{{ $of }} ? ' in {{ $to }}' : ''"></span></span>
    <button type="button" class="lv-link" x-show="{{ $of }}" x-cloak x-bind:aria-label="`Show ${ {{ $of }} } new in {{ $to }}`" wire:click="{{ $show }}" wire:loading.attr="aria-disabled" wire:target="{{ $show }}"><span>Show</span><span x-text="{{ $of }} + ' new'"></span></button>
</span>
