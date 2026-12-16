{{--
    Pelican v1.0.0's Files page (resources/views/filament/server/pages/list-files.blade.php), unchanged but where it
    is marked "livery": what shows while files are dragged over the page. LiveryProvider puts this ahead of Pelican's
    own. When Pelican moves to a new version, copy its file again and make the same change.
--}}
<x-filament-panels::page>
    <div
        x-data="fileDropZone(@js(\Filament\Facades\Filament::getTenant()->uuid))"
        @dragenter.window="onDragEnter($event)"
        @dragleave.window="onDragLeave($event)"
        @dragover.window.prevent
        @drop.window="onDrop($event)"
        class="relative"
    >
        {{-- livery: the window as the drop strip, the drawing's dashed frame lit round the whole page, and in its middle
             what dropping does and the folder the files go to, written as the path over the list writes it. No picture
             and no card, as the strip has none. --}}
        @php
            $folder = trim($this->path, '/');
            $folder = $folder === '' ? '/' : "/{$folder}/";
        @endphp
        <div x-show="isDragging" x-cloak x-transition.opacity.duration.70ms class="lv-drop-window">
            <div class="lv-drop-frame">
                <p class="lv-drop-words">Drop to upload</p>
                <p class="lv-drop-folder">Into <span class="lv-mono">{{ $folder }}</span></p>
            </div>
        </div>

        {{ $this->table }}
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
