{{-- What an API key can ask (Pages/ApiRequests): how to ask, once, then every request, a row each, in the order of a server's
     tabs, and what a refusal looks like. A row says what its request does, and opens to what it takes and what comes back. It is
     the browser that opens it: by a press, with no script, and where its own search or a link leads to what is in it. Not where
     the link was on another page of ours, nor does an older browser, so a script sees to those. --}}
@use('QuackHost\Livery\Icon')
@use('QuackHost\Livery\Pages\ApiKeys')
@use('QuackHost\Livery\Requests')
@php
    $refused = [
        400 => 'It can\'t be done as things are now, such as opening one port more than a server can have.',
        401 => 'The key isn\'t known: it may have been deleted, or not all of it was copied.',
        403 => 'The key doesn\'t work from the address it was used from, or its maker isn\'t allowed to do this on the server.',
        404 => 'There is no such thing, or the server isn\'t in your list.',
        409 => 'The server is being set up, restored or moved, or it is suspended.',
        422 => 'Something that was sent isn\'t right: `meta.source_field` is its name.',
        429 => 'It was asked too often: the header `Retry-After` says in how many seconds to ask again.',
        502 => 'The server isn\'t running, for a command, or its machine couldn\'t do it.',
        504 => 'The server\'s machine didn\'t answer. Ask again in a minute.',
    ];
@endphp
<x-filament-panels::page>
    @include('livery::still')
    <div class="lv-screen lv-requests" x-data="{
        shows() {
            const part = document.getElementById(location.hash.slice(1));
            const row = part?.closest('details');
            if (row && ! row.open) {
                row.open = true;
                part.scrollIntoView();
            }
        },
    }" x-init="shows()" x-on:hashchange.window="shows()" x-on:livewire:navigated.window="shows()">
        <div class="lv-requests-top">
            <p>Every request needs a key, which you make under <a class="lv-link" href="{{ ApiKeys::getUrl(panel: 'app') }}" wire:navigate.hover>API keys</a>. How to use one is in QuackVault: <a class="lv-link" href="https://vault.quack.host/quackplane/api/">Using the QuackPlane API</a>. The same list for programs is an OpenAPI file: <a class="lv-link" href="/docs/api/client.json">client.json</a>.</p>
            <nav aria-label="On this page">
                @foreach ($groups as $group)
                    <a class="lv-link" href="#{{ $group->id }}">{{ $group->name }}</a>
                @endforeach
                <a class="lv-link" href="#refused">When it is refused</a>
            </nav>
        </div>

        <section class="lv-panel" aria-labelledby="ask-title">
            <div class="lv-panel-head">
                <h2 id="ask-title">How to ask</h2>
            </div>
            <div class="lv-panel-body lv-request-part">
                <dl class="lv-request-pairs">
                    <div>
                        <dt>Where</dt>
                        <dd><span class="lv-mono">{{ $address }}</span> @includeIsolated('livery::copy-link', ['text' => $address, 'what' => 'the address'])<span class="lv-secondary">Each request below adds its own address to this one.</span></dd>
                    </div>
                    <div>
                        <dt>With your key</dt>
                        <dd>The header <code class="lv-mono">Authorization</code>, with your key after <code class="lv-mono">Bearer</code>, and <code class="lv-mono">Accept: application/json</code>.</dd>
                    </div>
                    <div>
                        <dt>For which server</dt>
                        <dd>In the place of <code class="lv-mono">{server}</code> goes its ID, which is in the address of its pages here, after <code class="lv-mono">/server/</code>.@if ($name !== null) That of {{ $name }} is <code class="lv-mono">{{ $server }}</code>.@endif</dd>
                    </div>
                    <div>
                        <dt>What it takes</dt>
                        <dd>Goes in the body as JSON, with the header <code class="lv-mono">Content-Type: application/json</code>. What is said to go in the address is put at its end: <code class="lv-mono">/files/list?directory=/plugins</code>.</dd>
                    </div>
                    <div>
                        <dt>What comes back</dt>
                        <dd>Is JSON too. What there is to say of a thing is in its <code class="lv-mono">attributes</code>, and a list has its things in <code class="lv-mono">data</code>. Times are in UTC.</dd>
                    </div>
                    <div>
                        <dt>How often</dt>
                        <dd>Up to {{ $often }}, all your keys together.</dd>
                    </div>
                </dl>
                @include('livery::api-example', ['says' => 'Says hello in a server\'s console', 'what' => 'the example', 'code' => implode(" \\\n  ", [
                    "curl $address/servers/$server/command",
                    '-H "Authorization: Bearer pacc_YourKey"',
                    '-H "Accept: application/json"',
                    '-H "Content-Type: application/json"',
                    "-d '{\"command\": \"say Hello from a script\"}'",
                ])])
            </div>
        </section>

        @foreach ($groups as $group)
            <section id="{{ $group->id }}" class="lv-panel" aria-labelledby="{{ $group->id }}-title">
                <div class="lv-panel-head">
                    <h2 id="{{ $group->id }}-title">{{ $group->name }}</h2>
                    <span class="lv-helper">{{ count($group->requests) }} requests</span>
                </div>
                <p class="lv-requests-may">{{ Requests::words($group->may) }}</p>
                @foreach ($group->requests as $request)
                    @php([$sent, $given] = [Requests::sent($request), Requests::given($request)])
                    <details class="lv-request">
                        <summary>
                            <span><span>{{ $request->words }}</span>@if ($request->final ?? false) <span class="lv-helper">Can't be undone</span>@endif</span>
                            <span class="lv-helper lv-mono">{{ $request->method }} {{ Requests::breaking($request->address) }}</span>
                            {{ Icon::of('chevron-down') }}
                        </summary>
                        <div id="{{ $request->id }}">
                            @if ($request->says !== '')
                                <p>{{ Requests::words($request->says) }}</p>
                            @endif
                            @if ($request->takes)
                                <div class="lv-request-part">
                                    <div>
                                        <h3>What it takes</h3>
                                        @include('livery::api-fields', ['fields' => $request->takes])
                                    </div>
                                    @if ($sent !== '')
                                        @include('livery::api-example', ['what' => "an example of what is sent to: $request->words", 'code' => $sent])
                                    @endif
                                </div>
                            @endif
                            <div class="lv-request-part">
                                <div>
                                    <h3>What comes back <span class="lv-helper lv-mono">{{ $request->gives->status ?? 200 }}</span></h3>
                                    <p>{{ Requests::words($request->gives->words) }}</p>
                                    @includeWhen($request->gives->fields ?? [], 'livery::api-fields', ['fields' => $request->gives->fields ?? []])
                                </div>
                                @if ($given !== '')
                                    @include('livery::api-example', ['what' => "an example of what comes back from: $request->words", 'code' => $given])
                                @endif
                            </div>
                        </div>
                    </details>
                @endforeach
            </section>
        @endforeach

        <section id="refused" class="lv-panel" aria-labelledby="refused-title">
            <div class="lv-panel-head">
                <h2 id="refused-title">When it is refused</h2>
            </div>
            <div class="lv-panel-body lv-request-part">
                <div>
                    <p>The answer's number says what kind of refusal it is, and <code class="lv-mono">detail</code> in it why, in words.</p>
                    <dl class="lv-request-pairs lv-request-numbers">
                        @foreach ($refused as $number => $words)
                            <div>
                                <dt class="lv-mono">{{ $number }}</dt>
                                <dd>{{ Requests::words($words) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
                @include('livery::api-example', ['what' => 'the example', 'code' => Requests::json(['errors' => [['code' => 'AccessDeniedHttpException', 'status' => '403', 'detail' => 'This key doesn\'t work from 203.0.113.77. To let it in from there: ' . ApiKeys::address()]]])])
            </div>
        </section>
    </div>
</x-filament-panels::page>
