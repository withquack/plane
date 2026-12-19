{{-- The head of the list of servers for whoever reaches more than their own (Whose): its title, and beside it the switch
     between the two, where they have both. The one pressed is the one QuackPlane opens on from then on. all: whether this
     is everyone's; both: whether there is a choice. --}}
<header class="lv-whose-head">
    <h1 class="fi-header-heading">Servers</h1>
    @if ($both)
        <nav class="lv-whose" aria-label="Whose servers" x-data>
            @foreach ([['yours', 'Yours', \QuackHost\Livery\Whose::yours(), ! $all], ['all', 'All', \QuackHost\Livery\Whose::all(), $all]] as [$list, $name, $url, $current])
                <a {{ \Filament\Support\generate_href_html($url) }} @if ($current) aria-current="page" @endif x-on:click="document.cookie = '{{ \QuackHost\Livery\Whose::COOKIE }}={{ $list }}; path=/; max-age=31536000; samesite=lax'">{{ $name }}</a>
            @endforeach
        </nav>
    @endif
</header>
