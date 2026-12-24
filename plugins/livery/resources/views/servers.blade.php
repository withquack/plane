{{-- The list of servers (Pages/ServerList), as the drawing's, with what opening an invite has just done over it. From
     1056px a row is one line, 160px tall: the island, the name and its state, where it is and what it runs, and who is on;
     under that the words stand under the name with the island at their right. The whole row is the link. --}}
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
        <ul class="lv-servers" wire:poll.visible.15s>
            @foreach ($rows as $row)
                <li wire:key="server-{{ $row['id'] }}">
                    <a {{ \Filament\Support\generate_href_html($row['url']) }} class="lv-server">
                        <span class="lv-island">@if ($row['island'])<img src="{{ $row['island'] }}" alt="" width="136" height="144" decoding="async" />@endif</span>
                        <span class="lv-server-name">
                            <span><span>{{ $row['name'] }}</span><span class="lv-tag lv-tag-{{ $row['color'] }}">{{ $row['word'] }}</span></span>
                            <span>
                                @if ($row['since'])
                                    <span>{{ $row['since'] }}</span>
                                @endif
                                @if ($row['owner'])
                                    <span>{{ $row['owner'] }}'s</span>
                                @endif
                                @if ($row['asking'])
                                    <span class="lv-secondary">{{ $row['asking'] }} asking to join</span>
                                @endif
                                @if ($row['newer'])
                                    <span class="lv-secondary">{{ $row['newer'] }}</span>
                                @endif
                                @if ($row['needs'])
                                    <span class="lv-secondary">Needs a {{ $row['needs'] }} login</span>
                                @endif
                                @if ($row['slow'])
                                    <span class="lv-secondary">Can't keep up</span>
                                @endif
                                @if ($row['almost'])
                                    <span class="lv-secondary">Storage is almost full</span>
                                @endif
                            </span>
                        </span>
                        <span class="lv-server-facts">
                            <span>
                                @if ($row['address'])
                                    <span class="lv-secondary"><span class="lv-mono">{{ $row['address'] }}</span>@if ($row['port']), port {{ $row['port'] }}@endif</span>
                                @endif
                                <span>{{ $row['game'] }}</span>
                                @if ($row['runs'])
                                    <span>{{ $row['runs'] }}</span>
                                @endif
                            </span>
                            <span>
                                @if ($row['on'])
                                    <span class="lv-secondary">{{ $row['on'] }}</span>
                                @endif
                                @if ($row['names'])
                                    <span>{{ $row['names'] }}</span>
                                @endif
                                @if ($row['memory'])
                                    <span class="lv-server-memory">
                                        <span aria-hidden="true"><span @class(['lv-figure-soon' => $row['memory']['share'] >= 70 && $row['memory']['share'] < 90, 'lv-figure-full' => $row['memory']['share'] >= 90]) style="width: {{ round($row['memory']['share']) }}%"></span></span>
                                        <span>{{ $row['memory']['words'] }}</span>
                                    </span>
                                @endif
                            </span>
                        </span>
                        {{ \QuackHost\Livery\Icon::of('arrow', class: 'lv-server-arrow') }}
                    </a>
                </li>
            @endforeach
        </ul>
        <p class="lv-servers-foot">Servers are ordered in the <a class="lv-link" href="{{ \QuackHost\Livery\Portal::url() }}">Client Portal</a>.</p>
    @endif
</x-filament-panels::page>
