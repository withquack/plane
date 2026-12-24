{{-- Send again, in the row of somebody who is invited (staff.blade.php): beside since when, as a link, and where the row is
     opened, as a button; one of the two is in sight. What it came to has its place, and the focus with it, until something
     else is pressed in the list (ServerStaff). As it takes over a second the place says so, and the button still has the focus
     under that, for a press again where no answer comes. Where too many were sent, how long to wait is said beside it. --}}
@props(['row', 'name', 'again'])
@php
    ['said' => $said, 'refused' => $refused] = ($again['row'] ?? '') === $row ? $again : ['said' => '', 'refused' => false];
    $sends = "sendAgain('$row')";
@endphp
<span @class(['lv-again', 'lv-again-refused' => $refused])>
    <button type="button" {{ $attributes->class(['lv-again-done' => $said && ! $refused]) }} aria-label="Send the invite to {{ $name }} again" wire:click="{{ $sends }}" wire:loading.attr="aria-disabled" wire:loading.class.delay.longest="lv-again-under" wire:target="{{ $sends }}">Send again</button>
    <span role="status" @class(['lv-helper', 'lv-wrong' => $refused]) data-again="{{ $row }}">{{ $said }}<span wire:loading.delay.longest wire:target="{{ $sends }}">Sending</span></span>
</span>
