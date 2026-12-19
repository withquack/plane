{{-- Pages ready before they are asked for. Once a page has settled, the screens in the navbar, and the pages in the
     admin side's list, are fetched in the background, one at a time, by Livewire's own prefetch (as if each link were
     pointed at), so opening one shows it at once; fresh.blade.php brings such a copy up to date if it has aged. Not in
     local development: PHP's own server there answers one request at a time, so the background fetches would queue in
     front of the reader's clicks. Kept across page changes (data-navigate-once). --}}
<script data-navigate-once>
    (() => {
        let timer;

        const links = () => [...document.querySelectorAll('.lv-screens a[href], .fi-sidebar-nav a[href]')].filter((link) =>
            [...link.attributes].some((attribute) => attribute.name.startsWith('wire:navigate'))
            && link.href !== window.location.href
            && !new URL(link.href).pathname.startsWith('/admin'));

        const warm = () => {
            clearTimeout(timer);
            const queue = links();
            const next = () => {
                const link = queue.shift();
                if (!link || document.hidden) return;
                link.dispatchEvent(new MouseEvent('mouseenter'));
                timer = setTimeout(next, 400);
            };
            timer = setTimeout(next, 1500);
        };

        document.addEventListener('livewire:navigated', warm);
    })();
</script>
