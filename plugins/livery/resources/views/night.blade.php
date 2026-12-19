{{-- Every picture stands in its reader's own hour: from 19:00 to 05:00, when it is night in Minecraft too, it is asked
     for as #night, which the same file answers by moonlight, so nothing more is loaded and nothing moves. The script of
     design's src/art/night.astro, for QuackPlane's own pictures alone: an egg's icon or a server's is someone else's. It
     is in the head, so a picture is turned as it is read in, before it is drawn, and so is one Livewire brings in later;
     it watches the document itself, which stays as wire:navigate changes the page in it. A plugin's own picture is in
     .lv-scene, which is nothing but that. --}}
<script data-navigate-once>
    {
        const hour = new Date().getHours();
        const light = hour >= 19 || hour < 5 ? '#night' : '';
        const turn = () => {
            for (const picture of document.querySelectorAll('.lv-picture > img, .lv-island > img, .lv-scene > img')) {
                const [file, asked = ''] = picture.src.split(/(?=#)/);
                if (asked !== light) picture.src = file + light;
            }
        };
        new MutationObserver(turn).observe(document.documentElement, { childList: true, subtree: true, attributeFilter: ['src'] });
    }
</script>
