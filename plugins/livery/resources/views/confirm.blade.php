{{-- What a click did, said where it was done, not in a toast. A field that saves as it is left (a port's note, a
     server's name) shows "Saved" in it, and a done message from the panel ("Port 24455 is open") shows in the head of
     the box worked in, then fades; the toast it came as is not shown. A failure, or a warning, stays a toast: those are
     worth the interruption. Set once, not again with each page Livewire swaps in (data-navigate-once). --}}
<script data-navigate-once>
    (() => {
        let last = null;
        let changed = null;
        const remember = (event) => {
            if (event.target instanceof Element) {
                last = event.target;
            }
        };
        document.addEventListener('pointerdown', remember, true);
        document.addEventListener('focusin', remember, true);
        // The field whose words were changed, for when it saves after the focus has moved on (Tab, a click away).
        document.addEventListener('change', (event) => {
            if (event.target instanceof Element) {
                changed = event.target;
            }
        }, true);

        const shown = (element) => element && document.contains(element) && element.getClientRects().length > 0;

        // Where to say it: in the field worked in, else in the head of the box worked in, else the page's first box.
        const place = (from = last) => {
            const field = from?.closest?.('.fi-input-wrp, .fi-ta-text-input');
            if (shown(field) && !field.closest('.fi-modal-window')) {
                return { in: field.closest('.fi-input-wrp') ?? field, inside: true };
            }
            const box = from?.closest?.('.fi-ta-ctn, .fi-section');
            const heading = (shown(box) ? box : document.querySelector('.fi-page .fi-ta-ctn, .fi-page .fi-section'))
                ?.querySelector('.fi-ta-header-heading, .fi-section-header-heading');
            const head = heading?.querySelector('.lv-list-head') ?? heading;
            return shown(head) ? { in: head, inside: false } : null;
        };

        const say = (words, from) => {
            const where = place(from);
            if (!where) {
                return false;
            }
            where.in.querySelectorAll(':scope > .lv-done').forEach((old) => old.remove());
            const done = Object.assign(document.createElement('span'), {
                className: where.inside ? 'lv-done lv-done-in' : 'lv-done',
                textContent: words,
            });
            done.setAttribute('role', 'status');
            where.in.append(done);
            setTimeout(() => done.classList.add('lv-done-gone'), 2400);
            setTimeout(() => done.remove(), 2800);
            return true;
        };

        // A done message from the panel: said in place, its toast left out.
        new MutationObserver((changes) => {
            for (const change of changes) {
                for (const node of change.addedNodes) {
                    const toast = node instanceof Element && (node.matches('.fi-no-notification.fi-status-success') ? node : node.querySelector?.('.fi-no-notification.fi-status-success'));
                    if (!toast || toast.dataset.lvSaid) {
                        continue;
                    }
                    toast.dataset.lvSaid = '1';
                    const words = toast.querySelector('.fi-no-notification-title')?.textContent.trim() || 'Done';
                    if (say(words)) {
                        toast.classList.add('lv-said');
                    }
                }
            }
        }).observe(document.body, { childList: true, subtree: true });

        // A field in a table that saves as it is left says so in itself.
        document.addEventListener('livewire:init', () => {
            window.Livewire.hook('commit', ({ commit, succeed }) => {
                if ((commit.calls ?? []).some((call) => call.method === 'updateTableColumnState')) {
                    succeed(() => setTimeout(() => say('Saved', changed ?? last), 0));
                }
            });
        });
    })();
</script>
