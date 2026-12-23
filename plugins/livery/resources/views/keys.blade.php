{{-- The family's header keys, as on quack.host: 0 goes home, 1 to 9 to the screens in the navbar, in its order, L opens
     the account menu, C the Client Portal and Q QuackPlane; and on the console, / goes to its command line, as it opens
     the chat in the game. Not while typing, nor with a modifier held. Set once, not again with each page Livewire swaps
     in (data-navigate-once), or a key would act as many times as pages had been opened. --}}
<script data-navigate-once>
    // The browser's timezone, for the panel to write times in (LiveryProvider reads it); times are kept in UTC.
    try {
        document.cookie = `lv_tz=${encodeURIComponent(Intl.DateTimeFormat().resolvedOptions().timeZone)}; path=/; max-age=31536000; samesite=lax`;
    } catch {}

    document.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.metaKey || event.altKey || event.repeat) return;
        const target = event.target;
        if (target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) return;
        const go = {
            '0': () => document.querySelector('.lv-home, .fi-sidebar-header-logo-ctn > a')?.click(),
            '/': () => document.getElementById('send-command')?.focus(),
            // Filament's menu opens on mousedown, not click, so the button's click() did nothing; opened as a key opens
            // it, it also puts the keyboard on its first item.
            l: () => {
                const menu = document.querySelector('.lv-account')?.closest('.fi-dropdown');
                if (menu && window.Alpine) window.Alpine.$data(menu).toggle(event);
            },
            // While this tab sends something it stays, so another site opens beside it (resources/js/sends.js).
            c: () => window.open(@js(\QuackHost\Livery\Portal::url()), window.Alpine?.store('liverySends')?.going() ? '_blank' : '_self'),
            q: () => window.Livewire.navigate(@js(\Filament\Facades\Filament::getPanel('app')->getUrl())),
        }[event.key.toLowerCase()];
        const screen = /^[1-9]$/.test(event.key) ? document.querySelector(`.lv-screens [data-screen-key="${event.key}"]`) : null;
        if (screen) screen.click();
        else if (go) go();
        else return;
        event.preventDefault();
    });
</script>
