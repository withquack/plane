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
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;
    use Illuminate\Support\Facades\Vite;
    use Livewire\Livewire;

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

        {{-- livery: Pelican's stylesheet holds most of what Filament's below does, and wherever both say the same,
             Filament's decides. A build can leave that out of Pelican's, in a stylesheet of its own, app-once.css, as
             QuackHost's does: a page asks for that one then, a third of the size. --}}
        @php
            $styles = (string) FilamentView::renderHook(PanelsRenderHook::STYLES_BEFORE, scopes: $renderHookScopes);

            if (
                (! Vite::isRunningHot()) &&
                str_contains((string) filament()->getTheme()->getHtml(), '/css/filament/filament/app.css') &&
                ($once = rescue(fn () => Vite::asset('resources/css/app-once.css'), null, false))
            ) {
                $styles = str_replace(Vite::asset('resources/css/app.css'), $once, $styles);
            }
        @endphp

        {!! $styles !!}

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

        {{-- livery: Livewire puts its styles and its script into pages that answer 200 alone. An error's page has a menu too,
             the account's or Log in's, and neither opened. --}}
        @if (view()->shared('liveryError'))
            @livewireStyles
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

        {{-- livery: a page is there before its scripts are, on a slow phone by a second. What is pressed, typed or ticked
             meanwhile is kept, and done once they have started: a press did nothing, a form loaded the page anew, and what
             was typed went. Of presses only the last counts, as one that does nothing is often made again. What the
             browser does by itself, such as following a link, it does at once. The rows of a list whose script draws it
             again (data-first-draw) are gone by then, and what was pressed on one is done to what stands in its place. --}}
        <script data-navigate-once @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
            {
                const early = new AbortController()
                const heard = { capture: true, signal: early.signal }
                const written = new Map()
                let last
                let press = null

                const now = (one, { event, wide } = {}) => one.isConnected ? one : wide === innerWidth ? document.elementFromPoint(event.pageX - scrollX, event.pageY - scrollY) : null
                const waits = (form) => [...form.attributes].some(({ name }) => /^(wire:|x-on:|@)submit/.test(name))

                addEventListener('click', (event) => {
                    const button = event.target.closest('button')
                    const sends = button?.type === 'submit' && button.form && ! waits(button.form)
                    last = { event, wide: innerWidth }
                    press = sends || event.target.closest('a[href]:not([href^="#"]), summary, label, input, select, textarea') ? null : last
                }, heard)

                addEventListener('submit', (event) => {
                    if (! waits(event.target)) return
                    event.preventDefault()
                    if (! event.submitter) press = { event }
                }, heard)

                addEventListener('input', ({ target }) => written.set(target, { was: ['checkbox', 'radio'].includes(target.type) ? target.checked : target.value, last }), heard)

                document.addEventListener('livewire:initialized', () => {
                    early.abort()

                    for (const [field, { was, last }] of written) {
                        if (typeof was === 'boolean') {
                            const there = now(field, last)
                            const box = there?.closest('label')?.control ?? there
                            if (box?.checked === ! was) box.click()
                        } else if (field.value !== was) {
                            field.value = was
                            for (const type of ['input', 'change']) field.dispatchEvent(new Event(type, { bubbles: true }))
                        }
                    }

                    // Once what was written has been taken in, as a button may be out of use until then.
                    if (press) setTimeout(() => {
                        const { event } = press
                        if (event.type === 'submit') return event.target.requestSubmit()
                        const there = now(event.target, press)
                        for (const type of event.detail ? ['mousedown', 'mouseup', 'click'] : ['click']) there?.dispatchEvent(new MouseEvent(type, event))
                    })
                }, { once: true })
            }
        </script>

        {{ FilamentView::renderHook(PanelsRenderHook::BODY_START, scopes: $renderHookScopes) }}

        {{ $slot }}

        @livewire(Notifications::class)

        {{-- livery: the admin side's list stands at the open page from the first frame, where Filament scrolls it once its
             scripts have started. --}}
        @if (filament()->getId() === 'admin')
            <script data-navigate-once @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
                {
                    const open = document.querySelector('.fi-main-sidebar .fi-sidebar-item.fi-active')
                    if (open?.offsetParent) open.closest('.fi-sidebar-nav').scrollTo(0, open.offsetTop - innerHeight / 2)
                }
            </script>
        @endif

        {{-- livery: all there is to see has been read here. --}}
        <span id="lv-end" hidden></span>

        {{ FilamentView::renderHook(PanelsRenderHook::SCRIPTS_BEFORE, scopes: $renderHookScopes) }}

        {{-- livery: the styles are fetched first, and then the scripts, twice their size, so a page is there a third of a
             second sooner on a slow phone. Filament's client for live broadcasts stays out where none are sent, as on
             Pelican: 21 KB that every first visit fetched and ran before anything on the page could be pressed. --}}
        @php
            foreach (FilamentAsset::getScripts() as $script) {
                $script->extraAttributes([...$script->getExtraAttributes(), 'fetchpriority' => 'low']);

                if ($script->getId() === 'echo' && blank(config('filament.broadcasting.echo'))) {
                    $script->loadedOnRequest();
                }
            }

            Livewire::useScriptTagAttributes(['fetchpriority' => 'low']);
        @endphp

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

        {{-- livery: as in the head. --}}
        @if (view()->shared('liveryError'))
            @livewireScripts
        @endif
    </body>
</html>
