{{-- The header of the login page and of an error's, quack.host's own: the goose and the name at the near end, which lead
     home, as on every site in the family; at the far end the way home to quack.host, and Log in, whose menu is
     quack.host's, for whoever meant the Client Portal. At the same pixels as the header on every page once logged in,
     and whoever is logged in has that page's corner here too, with their account in Log in's place. --}}
<header class="lv-bar">
    <div class="lv-bar-inner">
        <a href="{{ url('/') }}" class="lv-item">@include('livery::brand')</a>
        @if (Filament\Facades\Filament::auth()->check())
            @livewire('livery-corner')
        @else
        <div class="lv-bar-end">
            @include('livery::fly-home')
            <div class="lv-login" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                <button type="button" class="lv-item lv-account" aria-controls="lv-login-menu" x-bind:aria-expanded="open" x-on:click="open = ! open">
                    <span class="lv-account-name">Log in</span>
                    {{-- GooseQuack on a blue tile, as on quack.host's account button (goose-avatar.astro in land). --}}
                    <svg viewBox="0 0 16 16" width="32" height="32" shape-rendering="crispEdges" aria-hidden="true">
                        <rect width="16" height="16" fill="#0f62fe"></rect>
                        <path fill="#fff" d="M5 2h4v1H5zM4 3h6v3H4zM5 6h4v1H5zM5 7h3v3H5zM4 10h6v1H4zM3 11h8v1H3zM2 12h10v4H2z"></path>
                        <rect x="8" y="4" width="1" height="1" fill="#161616"></rect>
                        <rect class="lv-upper" x="10" y="4" width="3" height="1" fill="#ff9c20"></rect>
                        <rect x="10" y="5" width="2" height="1" fill="#ff9c20"></rect>
                    </svg>
                </button>
                <div id="lv-login-menu" class="lv-login-menu" x-show="open" x-cloak>
                    <a href="https://client.quack.host">@include('livery::menu-item', ['name' => 'Client Portal', 'does' => 'Orders and invoices', 'key' => 'C'])</a>
                    <a href="{{ url('/') }}">@include('livery::menu-item', ['name' => 'QuackPlane', 'does' => 'Run your server', 'key' => 'Q'])</a>
                </div>
            </div>
        </div>
        @endif
    </div>
</header>
