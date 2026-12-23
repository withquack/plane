{{--
    Filament 5.11.4's page layout (vendor/filament/filament/resources/views/components/layout/base.blade.php), unchanged
    but for what is marked "livery" below. LiveryProvider puts this ahead of Filament's own. When Filament moves to a new
    version, copy its file again and make the same changes.
--}}
@props([
    'livewire' => null,
])

@php
    use Filament\Livewire\Notifications;
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;
    use Illuminate\Support\Facades\Vite;

    $renderHookScopes = $livewire?->getRenderHookScopes();

    $cspNonce = Vite::cspNonce();
@endphp

<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ __('filament-panels::layout.direction') ?? 'ltr' }}"
    @class([
        'fi',
        'dark' => filament()->hasDarkMode() && filament()->isDarkModeForced(),
    ])
>
    <head>
        {{ FilamentView::renderHook(PanelsRenderHook::HEAD_START, scopes: $renderHookScopes) }}

        <meta charset="utf-8" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        {{-- On a phone whose browser can, the page is as tall as its keyboard leaves it (livery). --}}
        <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content" />

        @if ($favicon = filament()->getFavicon())
            <link rel="icon" href="{{ $favicon }}" />
        @endif

        @php
            $title = trim(strip_tags($livewire?->getTitle() ?? view()->shared('liveryTitle', ''))); // livery: an error's (pelican/errors/layout)
            $brandName = trim(strip_tags(filament()->getBrandName()));
        @endphp

        {{-- livery: the browser's title as on every site in the family, "QuackHost / Page name". --}}
        <title>QuackHost / {{ filled($title) ? $title : $brandName }}</title>

        {{-- livery: the family's type, fetched with the page rather than once its styles ask for it, so a page opened
             anew draws in IBM Plex from its first frame. Without, it drew in the fallback first and every line of text
             moved as Plex came in. Latin is what QuackPlane writes in; the other scripts load as they are needed. A build
             that has these four inside the stylesheet, as QuackHost's does, has no such files, and none is fetched here. --}}
        @foreach ([
            'node_modules/@fontsource/ibm-plex-sans/files/ibm-plex-sans-latin-300-normal.woff2',
            'node_modules/@fontsource/ibm-plex-sans/files/ibm-plex-sans-latin-400-normal.woff2',
            'node_modules/@fontsource/ibm-plex-sans/files/ibm-plex-sans-latin-600-normal.woff2',
            'node_modules/@fontsource/ibm-plex-mono/files/ibm-plex-mono-latin-400-normal.woff2',
        ] as $font)
            @if ($fontUrl = rescue(fn () => \Illuminate\Support\Facades\Vite::asset($font), null, false))
                <link rel="preload" href="{{ $fontUrl }}" as="font" type="font/woff2" crossorigin />
            @endif
        @endforeach

        {{-- livery: nothing is drawn until the browser has read all there is to see, as on every site in the family. Drawn
             sooner, a page came in pieces on a slow phone, a list's rows after its header, and one pushed the other. What
             it waits for stands before the scripts at the page's end, so nobody waits for those. Browsers that do not know
             the line ignore it. --}}
        <link rel="expect" href="#lv-end" blocking="render" />

        {{ FilamentView::renderHook(PanelsRenderHook::STYLES_BEFORE, scopes: $renderHookScopes) }}

        <style>
            [x-cloak=''],
            [x-cloak='x-cloak'],
            [x-cloak='1'] {
                display: none !important;
            }

            [x-cloak='inline-flex'] {
                display: inline-flex !important;
            }

            @media (max-width: 1023px) {
                [x-cloak='-lg'] {
                    display: none !important;
                }
            }

            @media (min-width: 1024px) {
                [x-cloak='lg'] {
                    display: none !important;
                }
            }
        </style>

        @filamentStyles

        {{ filament()->getTheme()->getHtml() }}
        {{ filament()->getFontPreloadHtml() }}
        {{ filament()->getMonoFontPreloadHtml() }}
        {{ filament()->getSerifFontPreloadHtml() }}
        {{ filament()->getFontHtml() }}
        {{ filament()->getMonoFontHtml() }}
        {{ filament()->getSerifFontHtml() }}

        <style>
            :root {
                --font-family: '{!! filament()->getFontFamily() !!}';
                --font-family-mono: '{!! filament()->getMonoFontFamily() !!}';
                --font-family-serif: '{!! filament()->getSerifFontFamily() !!}';
                --sidebar-width: {{ filament()->getSidebarWidth() }};
                --sidebar-collapsed-width: {{ filament()->getCollapsedSidebarWidth() }};
                --default-theme-mode: {{ filament()->getDefaultThemeMode()->value }};
            }

            html.fi {
                --livewire-progress-bar-color: var(--primary-500);
            }
        </style>

        @stack('styles')

        {{ FilamentView::renderHook(PanelsRenderHook::STYLES_AFTER, scopes: $renderHookScopes) }}

        @if (! filament()->hasDarkMode())
            <script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
                localStorage.setItem('filament:theme:mode', 'light')
            </script>
        @elseif (filament()->isDarkModeForced())
            <script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
                localStorage.setItem('filament:theme:mode', 'dark')
            </script>
        @else
            <script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
                const loadDarkMode = () => {
                    window.theme =
                        localStorage.getItem('filament:theme:mode') ?? @js(filament()->getDefaultThemeMode()->value)

                    if (
                        window.theme === 'dark' ||
                        (window.theme === 'system' &&
                            window.matchMedia('(prefers-color-scheme: dark)')
                                .matches)
                    ) {
                        document.documentElement.classList.add('dark')
                    }
                }

                loadDarkMode()

                document.addEventListener('livewire:navigated', loadDarkMode)
            </script>
        @endif

        {{ FilamentView::renderHook(PanelsRenderHook::HEAD_END, scopes: $renderHookScopes) }}
    </head>

    <body
        {{
            $attributes
                ->merge($livewire?->getExtraBodyAttributes() ?? [], escape: false)
                ->class([
                    'fi-body',
                    'fi-panel-' . filament()->getId(),
                ])
        }}
    >
        {{-- livery: has the browser unpack the family's type while it reads the rest of the page. It would otherwise begin
             on each font where a line first uses it, and could draw the first frame in another and move the text in the
             next. --}}
        <script data-navigate-once @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
            for (const font of ['300 1em "IBM Plex Sans"', '400 1em "IBM Plex Sans"', '600 1em "IBM Plex Sans"', '400 1em "IBM Plex Mono"']) document.fonts.load(font)
        </script>

        {{ FilamentView::renderHook(PanelsRenderHook::BODY_START, scopes: $renderHookScopes) }}

        {{ $slot }}

        @livewire(Notifications::class)

        {{-- livery: all there is to see has been read here. --}}
        <span id="lv-end" hidden></span>

        {{ FilamentView::renderHook(PanelsRenderHook::SCRIPTS_BEFORE, scopes: $renderHookScopes) }}

        @filamentScripts(withCore: true)

        @if (filament()->hasBroadcasting() && config('filament.broadcasting.echo'))
            <script
                data-navigate-once
                @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif
            >
                window.Echo = new window.EchoFactory(@js(config('filament.broadcasting.echo')))

                window.dispatchEvent(new CustomEvent('EchoLoaded'))
            </script>
        @endif

        @if (filament()->hasDarkMode() && (! filament()->isDarkModeForced()))
            <script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
                loadDarkMode()
            </script>
        @endif

        @stack('scripts')

        {{ FilamentView::renderHook(PanelsRenderHook::SCRIPTS_AFTER, scopes: $renderHookScopes) }}

        {{ FilamentView::renderHook(PanelsRenderHook::BODY_END, scopes: $renderHookScopes) }}
    </body>
</html>
