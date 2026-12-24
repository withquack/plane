{{-- The list of servers (Pages/ServerList), as the drawing's, with what opening an invite has just done over it. From
     1056px a row is one line, 160px tall: the island, the name and its state, where it is and what it runs, and who is on;
     under that the words stand under the name with the island at their right. The whole row is the link. It is as tall in every
     state its server comes to by itself, so the one under it is always where it was: how it is takes one line, whatever there is
     to say, and who is on keeps its room while nobody can be (screens.css). --}}
<x-filament-panels::page>
    @include('livery::still')
    @if ($notice)
        <section class="lv-notice" role="status">
            <h2>You're on the staff of {{ $notice['server'] }}</h2>
            <p>{{ $notice['owner'] }} lets you {{ $notice['lets'] }}.</p>
        </section>
    @endif
    @if ($rows->isEmpty())
        @include('livery::no-servers')
    @else
        {{-- What there is to do about a server's bill, and that QuackHost closes. --}}
        @if ($bill)
            <section class="lv-notice lv-notice-{{ $bill['tone'] }}" role="{{ $bill['tone'] === 'error' ? 'alert' : 'status' }}" wire:key="bill">
                <h2>{{ $bill['title'] }}</h2>
                <p>{{ $bill['text'] }}</p>
                <a href="{{ $bill['href'] }}" class="lv-button">{{ $bill['act'] }}</a>
            </section>
        @endif
        @if ($closing)
            @include('livery::closing', $closing)
        @endif
        <ul class="lv-servers" wire:poll.visible.15s>
            @foreach ($rows as $row)
                <li wire:key="server-{{ $row['id'] }}">
                    <a {{ \Filament\Support\generate_href_html($row['url']) }} class="lv-server">
                        <span class="lv-island">@if ($row['island'])<img src="{{ $row['island'] }}" alt="" width="136" height="144" decoding="async" />@endif</span>
                        <span class="lv-server-name">
                            <span class="lv-server-title">
                                <span>{{ $row['name'] }}</span>
                                <span class="lv-server-state">
                                    <span class="lv-tag lv-tag-{{ $row['color'] }}">{{ $row['word'] }}</span>
                                    @foreach ($row['tags'] as [$beside, $its])
                                        <span class="lv-tag lv-tag-{{ $its }}">{{ $beside }}</span>
                                    @endforeach
                                </span>
                            </span>
                            {{-- On a phone its state goes under the name, with its address, as in the head of its screens. --}}
                            <span class="lv-server-where">
                                <span class="lv-head-state">
                                    <span class="lv-tag lv-tag-{{ $row['color'] }}">{{ $row['word'] }}</span>
                                    @foreach ($row['tags'] as [$beside, $its])
                                        <span class="lv-tag lv-tag-{{ $its }}">{{ $beside }}</span>
                                    @endforeach
                                </span>
                                @if ($row['address'])
                                    <span class="lv-secondary"><span class="lv-mono">{{ $row['address'] }}</span>@if ($row['port']), port {{ $row['port'] }}@endif</span>
                                @endif
                                @if ($row['owner'])
                                    <span class="lv-head-owner"><span>{{ $row['owner'] }}</span>'s</span>
                                @endif
                            </span>
                            {{-- Since when, and what is to be known or done, the most pressing of it first. One that is back from its last day has less to say, in the same room (x-room). --}}
                            <span class="lv-server-hows" x-room wire:ignore.self><span @class(['lv-server-how', 'lv-server-how-all' => $row['standing']])>
                                @if ($row['also'])
                                    <span>{{ $row['also'] }}</span>
                                @endif
                                @if ($row['since'])
                                    <span class="lv-server-since">{{ $row['since'] }}</span>
                                @endif
                                @if ($row['needs'])
                                    <span class="lv-secondary">Needs a {{ $row['needs'] }} login</span>
                                @endif
                                @if ($row['almost'])
                                    <span class="lv-secondary">Storage is almost full</span>
                                @endif
                                @if ($row['asking'])
                                    <span class="lv-secondary">{{ $row['asking'] }} asking to join</span>
                                @endif
                                @if ($row['slow'])
                                    <span class="lv-secondary">Can't keep up</span>
                                @endif
                                @if ($row['newer'])
                                    <span class="lv-secondary">{{ $row['newer'] }}</span>
                                @endif
                            </span></span>
                        </span>
                        <span class="lv-server-facts">
                            <span>
                                <span class="lv-server-at">
                                    @if ($row['address'])
                                        <span class="lv-secondary"><span class="lv-mono">{{ $row['address'] }}</span>@if ($row['port']), port {{ $row['port'] }}@endif</span>
                                    @endif
                                    @if ($row['owner'])
                                        <span class="lv-head-owner"><span>{{ $row['owner'] }}</span>'s</span>
                                    @endif
                                </span>
                                <span class="lv-server-game">{{ $row['game'] }}</span>
                                @if ($row['software'])
                                    <span>{{ $row['software'] }}</span>
                                @endif
                            </span>
                            <span @class(['lv-server-off' => ! $row['runs']])>
                                @if ($row['on'])
                                    <span class="lv-secondary">{{ $row['on'] }}</span>
                                @endif
                                <span @class(['lv-server-memory', 'lv-server-off' => ! $row['memory']['known']])>
                                    <span aria-hidden="true"><span @class(['lv-figure-soon' => $row['memory']['share'] >= 70 && $row['memory']['share'] < 90, 'lv-figure-full' => $row['memory']['share'] >= 90]) style="width: {{ round($row['memory']['share']) }}%"></span></span>
                                    <span class="lv-server-words" data-most="{{ $row['memory']['most'] }}"><span>{{ $row['memory']['words'] }}</span></span>
                                </span>
                                {{-- Room for two lines of them, whether they take both or would take three: how many there are is over it. --}}
                                <span class="lv-server-names">{{ $row['names'] }}</span>
                            </span>
                        </span>
                        {{ \QuackHost\Livery\Icon::of('arrow', class: 'lv-server-arrow') }}
                    </a>
                </li>
            @endforeach
        </ul>
        @if (! $closing)
            <p class="lv-servers-foot">Servers are ordered in the <a class="lv-link" href="{{ \QuackHost\Livery\Portal::url() }}">Client Portal</a>.</p>
        @elseif ($closing['own'] && ! $closing['day']->over)
            <p class="lv-servers-foot">What is left to pay, and how to end a server sooner, is in the <a class="lv-link" href="{{ \QuackHost\Livery\Portal::url() }}">Client Portal</a>.</p>
        @endif
    @endif
    @if ($closing && $closing['day']->over)
        <p class="lv-servers-foot">Invoices are in the <a class="lv-link" href="{{ \QuackHost\Livery\Portal::url() }}">Client Portal</a> until {{ $closing['day']->kept() }}.</p>
    @endif
</x-filament-panels::page>
