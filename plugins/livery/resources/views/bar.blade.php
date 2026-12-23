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
            @include('livery::log-in')
        </div>
        @endif
    </div>
</header>
