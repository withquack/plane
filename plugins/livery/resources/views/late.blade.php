{{-- One of what a screen says over its list, or at a form's foot, that came by itself, in the head's few words
     (server-head.blade.php): out of sight until there is something to bring, and a press shows it there
     (resources/js/comes.js). --}}
<button
    type="button" @class(['lv-link lv-how-thing', 'lv-how-last' => $kind === 'waits']) wire:key="late-{{ $kind }}" hidden x-data
    x-bind:hidden="! $store.liveryLate.kinds.includes('{{ $kind }}')" x-on:click="$bring('{{ $kind }}')"
>{{ $says }}</button>
