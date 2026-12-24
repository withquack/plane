{{--
    livery's error page, in place of Pelican v1.0.0's (resources/views/errors/layout.blade.php), which LiveryProvider
    finds this ahead of. Drawn as QuackPlane's drawing has its 404 (drawings/plane in design) and worded as the Client
    Portal's: what happened and what to do, with no number and nothing of the panel's insides, and the way back to your
    servers. Pelican's own pages for each error (400 to 503) lead here with a code, a title and a subtitle; a page
    someone may not open reads as one that is not there, so nothing of it shows. An admin still reads what a fault was.
--}}
@php
    // An address that is no page's at all is turned away before any panel starts, and the theme comes with the panel.
    if (!filament()->getCurrentPanel()) {
        rescue(function () {
            filament()->setCurrentPanel(filament()->getDefaultPanel());
            filament()->bootCurrentPanel();
        }, report: false);
    }
    $said = trim((string) ($subtitle instanceof \Closure ? $subtitle() : $subtitle));
    [$name, $heading, $lead] = match ((string) $code) {
        '403', '404' => ['Page not found', 'This page flew south.', 'The page you are looking for has moved, or never existed. Your servers are still where you left them.'],
        '419' => ['Page expired', 'That page sat open too long.', 'So it was not sent, and nothing changed. Go back, load the page again, and press the button again.'],
        '500' => ['A fault on our side', 'A fault on our side.', 'It is ours, not yours. Load the page again in a minute; if it still fails, write to howdy@quack.host.'],
        default => [$title, "$title.", $said],
    };
    $fault = (string) $code === '500' && user()?->isRootAdmin() ? $said : '';
    // Nothing is there, rather than something of ours having failed.
    $gone = in_array((string) $code, ['403', '404', '419'], true);
    // For the browser's title and the scripts (filament-panels/components/layout/base), what stands under the page
    // (LiveryTheme), and what its account menu offers (filament-panels/components/user-menu).
    view()->share(['liveryTitle' => $name, 'liveryError' => true, 'liveryGone' => $gone]);
@endphp
<x-filament-panels::layout.simple>
    <div class="lv-gone">
        <div>
            <h1 class="fi-simple-header-heading">{{ $heading }}</h1>
            <p class="lv-gone-text">{{ $lead }}</p>
            @if ($fault !== '')
                <p class="lv-fault">{{ $fault }}</p>
            @endif
            <a href="{{ url('/') }}" class="lv-button">Back to your servers</a>
        </div>
        {{-- The goose that flew south; and where something of ours fails, the works, as on the family's other sites. --}}
        @include('livery::picture', ['name' => $gone ? 'lost' : 'works', 'width' => 208, 'class' => 'lv-scene'])
    </div>
</x-filament-panels::layout.simple>
