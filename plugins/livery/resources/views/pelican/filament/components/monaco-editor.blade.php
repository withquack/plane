{{--
    In the place of Pelican's editor (resources/views/filament/components/monaco-editor.blade.php), which loads Monaco from
    Cloudflare's servers: a plain field in Plex Mono, as nothing on a page here comes from anybody else's (tests/outside.php).
    It is on the admin side alone, for an egg's install script and a server's install log. Customers write in Files' own
    editor (files.js).
--}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament::input.wrapper :valid="!$errors->has($getStatePath())" class="fi-fo-textarea">
        {{-- Pelican fills it in anew by this event alone: with another egg's script (CopyFrom), or once the egg was read again. --}}
        <textarea
            id="{{ $getId() }}"
            class="lv-script"
            rows="32"
            wrap="off"
            autocapitalize="off"
            autocomplete="off"
            autocorrect="off"
            spellcheck="false"
            @readonly($isDisabled())
            @if ($errors->has($getStatePath())) aria-invalid="true" @endif
            {{ $applyStateBindingModifiers('wire:model') }}="{{ $getStatePath() }}"
            x-data
            x-on:set-content.camel.window="$wire.$set(@js($getStatePath()), $event.detail.content, false)"
        >
{{ $getState() }}</textarea>
    </x-filament::input.wrapper>
</x-dynamic-component>
