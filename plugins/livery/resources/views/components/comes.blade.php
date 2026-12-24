@props(['of' => [], 'is' => null, 'at' => 'list'])
{{-- What the lines over a list stand in, or those at a form's foot, that come and go as the server does: why it can't start, that its
     storage is almost full, what it starts without, or what waits for its next start. Each is in the slot with what it is about in
     data-about, "cause", "room", "left" or "waits", and of several that are so one is there, the most pressing.

     of: those that are so, that one first. is: the same for Alpine, where the page's own script keeps it from then on.
     at: over a "list", in its panel, at a form's "foot", or over panels, in a box of its own on the "page".

     Nothing moves for them by itself (resources/js/comes.js). What comes while the page is open is said under the server's name
     first, where a press shows it, and what ends leaves its room, with what became of it in it, until that is closed. --}}
<div data-comes="{{ $of[0] ?? '' }}" @if ($is === null) x-comes wire:ignore.self @else x-comes="{{ $is }}" @endif>
    @if ($is === null)
        <span hidden data-of="{{ implode(' ', $of) }}"></span>
    @endif
    {{ $slot }}
    {{-- There from the first frame, with nothing in it and no room taken, so what it says is read out as it comes. --}}
    <div class="lv-past lv-past-{{ $at }}" data-past @if ($is === null) wire:ignore @endif>
        <p role="status"></p>
        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet">Close</button>
    </div>
</div>
