{{-- A page shown from a saved copy is brought up to date where it stands: each of its Livewire parts is drawn again by
     the server, in place, so a server's state, figures and limits are as they are now, not as they were when the copy
     was made. Livewire shows a copy in three ways: Back and Forward bring a page back as it was left; a link is fetched
     while it is pointed at (or by warm.blade.php), and a click within the next 30 seconds shows that copy; and the
     browser may keep a whole page in memory for Back. A copy fetched less than two seconds before it is shown is taken
     as it is. A console has no use for a copy, with Back or Forward either: a server that is down sends no log, so its last
     one comes with the page as that is fetched. And a page all of which is another now, as its server's state is, is fetched
     again and comes in its own place, by window.Livery.again(): loaded anew, it would end what its tab sends
     (resources/js/sends.js).

     What is kept from page to page (@persist), as Pelican's upload manager is, is no part of the copy and is left alone: it
     is from the list of servers, say, or from another server, and Filament refuses a request that has parts of two of those,
     with all that is asked in it.

     A tab that was open as QuackPlane was updated has the scripts of before, and a page's newer ones would run beside
     them. The next page its reader goes to is loaded anew, or, while the tab sends something, the first after that.
     Kept across page changes (data-navigate-once). --}}
<script data-navigate-once>
    (() => {
        // When each link was first pointed at, so when Livewire fetched its page: it fetches a link's page once and
        // keeps it for 30 seconds.
        const fetched = new Map();
        let restored = false;

        const refresh = () => window.Livewire?.all().filter(({ el }) => !el.closest('[x-persist]')).forEach(({ $wire }) => $wire?.$refresh());

        document.addEventListener('mouseenter', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (!link || ![...link.attributes].some((attribute) => attribute.name.startsWith('wire:navigate'))) return;
            const at = fetched.get(link.href);
            if (!at || Date.now() - at > 30000) fetched.set(link.href, Date.now());
        }, true);

        document.addEventListener('livewire:navigate', (event) => {
            restored = Boolean(event.detail?.history && event.detail?.cached);
        });

        const version = () => document.querySelector('meta[name="livery"]')?.content;
        const own = version();

        document.addEventListener('livewire:navigated', () => {
            if (version() !== own && !window.Alpine?.store('liverySends')?.going()) return window.location.reload();
            const at = fetched.get(window.location.href);
            fetched.delete(window.location.href);
            const age = at ? Date.now() - at : 0;
            const ahead = !restored && age > 2000 && age < 30000;
            // Until then, what is on it is from when it was fetched (resources/js/still.js); one that was left says so itself.
            if (ahead) document.body.dataset.heard = at;
            if (restored || ahead) refresh();
            restored = false;
        });

        window.addEventListener('pageshow', (event) => event.persisted && refresh());

        // Livewire fetches a page it has no copy of as its reader goes back to it, so it is told of one that there is none of.
        const fetchAnew = (state) => window.dispatchEvent(new PopStateEvent('popstate', { state: { ...state, alpine: { ...state?.alpine, snapshotIdx: 'none' } } }));

        window.addEventListener('popstate', (event) => {
            const { state } = event;
            if (!event.isTrusted || !state?.alpine || !/^\/server\/[^/]+\/console\/?$/.test(window.location.pathname)) return;
            event.stopImmediatePropagation();
            fetchAnew(state);
        }, { capture: true });

        window.Livery = { ...window.Livery, again: () => fetchAnew({ alpine: { url: window.location.href } }) };
    })();
</script>
