{{-- QuackPlane's navbar (Livewire\Navbar): the drawing's, at land's sizes. The screen the reader is on keeps its fill, as
     the page's title is the server's name and nothing else says which of its screens this is. From 1056px to 1312px the
     screens take the room "Fly home" had, which is then its tile alone. Below 1056px they are in a menu, and the button that
     opens it has the name of the screen the reader is on, where the strip has the word QuackPlane elsewhere. The menu is the
     whole screen under the strip, rows 48px tall, the current one with the lighter fill and the orange rail, beside a screen
     what waits for the reader there, and last the list of servers, in words, as the goose alone leads there meanwhile. Drawn
     whole by the server, so nothing in it waits for a script but the two menus. --}}
@php($at = $screens->firstWhere('current', true))
<div class="lv-nav-ctn">
    <header
        class="lv-nav"
        x-data="{ menu: false }"
        x-effect="document.documentElement.classList.toggle('lv-nav-open', menu)"
        x-on:keydown.escape.window="if (menu) { menu = false; $refs.menuButton.focus() }"
        x-on:click.outside="menu = false"
    >
        <div class="lv-nav-inner">
            <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }} @class(['lv-item', 'lv-home', 'lv-home-goose' => $screens->isNotEmpty()])>@include('livery::brand')</a>

            @if ($screens->isNotEmpty())
                <button type="button" x-ref="menuButton" class="lv-item lv-nav-menu-btn" aria-label="{{ $at ? "{$at['label']}, and this server's other screens" : "This server's screens" }}" aria-controls="lv-screen-menu" aria-expanded="false" x-bind:aria-expanded="menu" x-on:click="menu = ! menu">
                    {{ $at['label'] ?? 'Screens' }}
                    <svg viewBox="0 0 32 32" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M16 22 6 12l1.4-1.4 8.6 8.6 8.6-8.6L26 12z"/></svg>
                </button>
            @endif

            @if ($screens->isNotEmpty())
                <nav aria-label="Screens" class="lv-screens">
                    @foreach ($screens as $screen)
                        <a {{ \Filament\Support\generate_href_html($screen['url']) }} class="lv-item" data-screen-key="{{ $loop->iteration }}" @if ($screen['current']) aria-current="page" @endif>{{ $screen['label'] }}</a>
                    @endforeach
                </nav>
            @endif

            <div @class(['lv-corner', 'lv-corner-tile' => $server])>
                <x-filament-panels::user-menu />
            </div>
        </div>

        @if ($screens->isNotEmpty())
            <nav id="lv-screen-menu" aria-label="Screens" class="lv-screen-menu" x-show="menu" x-cloak>
                @if ($server)
                    <p>{{ $server->name }}</p>
                @endif
                @foreach ($screens as $screen)
                    <a {{ \Filament\Support\generate_href_html($screen['url']) }} @if ($screen['current']) aria-current="page" @endif>
                        {{ $screen['label'] }}
                        @if (filled($screen['note'] ?? null))
                            <span>{{ $screen['note'] }}</span>
                        @endif
                    </a>
                @endforeach
                @if ($server)
                    <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }} class="lv-screen-menu-last">{{ \QuackHost\Livery\Whose::reach()['all'] ? 'Servers' : 'Your servers' }}</a>
                @endif
            </nav>
        @endif
    </header>

    <x-filament-actions::modals />
</div>
