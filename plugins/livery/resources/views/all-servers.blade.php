{{-- Every server an administrator reaches (Pages/AllServers), as the drawing's: a line each, by name, and over them a field
     that finds one as it is typed in: each word by itself, so "marina harbor" finds Marina's Harbor Lights. What is in the
     field is kept with the page in the browser's history, so Back from a server finds the list as it was left; it is in no
     address, as it may be a customer's. On a phone a server is two lines, its name and state over whose it is and where. --}}
<x-filament-panels::page>
    @include('livery::still')
    <section
        class="lv-screen lv-panel lv-all"
        aria-label="All servers"
        x-data="{
            query: history.state?.find ?? '',
            words() { return this.query.toLowerCase().split(/\s+/).filter(Boolean) },
            has(row) { return this.words().every((word) => row.dataset.find.includes(word)) },
            {{-- Not by a ref: Livewire draws the page again from a copy, which has none. --}}
            found() { return [...this.$root.querySelectorAll('[data-find]')].filter((row) => this.has(row)).length },
            said() {
                const all = `${this.$wire.total} ${this.$wire.total === 1 ? 'server' : 'servers'}`;
                return this.words().length ? `${this.found()} of ${all}` : all;
            },
        }"
        x-init="$watch('query', () => history.replaceState({ ...history.state, find: query }, ''))"
    >
        <div class="lv-all-head">
            <div>
                <label for="server-find" class="lv-label">Find a server by its name, address or owner</label>
                <input id="server-find" type="search" class="lv-field" x-model="query" autocomplete="off" autocapitalize="off" spellcheck="false" aria-controls="all-rows" />
            </div>
            <p class="lv-helper" role="status" x-text="said()">{{ $this->total }} {{ $this->total === 1 ? 'server' : 'servers' }}</p>
        </div>
        <div class="lv-all-row lv-all-th" aria-hidden="true">
            <span class="lv-all-name">Server</span>
            <span>Owner</span>
            <span>Address</span>
            <span>Runs</span>
            <span>Since</span>
        </div>
        <div id="all-rows" wire:poll.visible.15s @if ($waits) wire:init="ask" @endif>
            @foreach ($rows as $row)
                <a {{ \Filament\Support\generate_href_html($row['url']) }} class="lv-all-row lv-opens" data-find="{{ $row['find'] }}" x-show="has($el)" wire:key="server-{{ $row['id'] }}">
                    <span class="lv-all-name">
                        <span>{{ $row['name'] }}</span>
                        @if ($row['word'])
                            <span class="lv-tag lv-tag-{{ $row['color'] }}">{{ $row['word'] }}</span>
                        @endif
                        @foreach ($row['tags'] as [$beside, $its])
                            <span class="lv-tag lv-tag-{{ $its }}">{{ $beside }}</span>
                        @endforeach
                        <span class="lv-all-under lv-helper"><span>{{ $row['owner'] }}'s</span><span class="lv-mono">{{ $row['address'] }}</span></span>
                    </span>
                    <span>{{ $row['owner'] }}</span>
                    <span class="lv-mono">{{ $row['address'] }}</span>
                    <span class="lv-helper">{{ $row['runs'] }}</span>
                    <span class="lv-helper">{{ $row['since'] }}</span>
                </a>
            @endforeach
        </div>
        <p class="lv-all-none lv-helper" x-show="words().length && ! found()" x-cloak>No server has “<span x-text="query.trim()"></span>” in its name, its address or its owner's name.</p>
    </section>
</x-filament-panels::page>
