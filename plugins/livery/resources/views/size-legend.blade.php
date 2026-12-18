{{-- Over a server's size in its settings: the title, and the way to change it, which is ordered in the Client Portal, as
     quack.host says a server's size can be changed at any time. A server made by hand, such as one given to a community,
     has no order to change it on, so its owner writes to us. --}}
<span class="lv-legend">Size <a href="{{ $server->external_id ? 'https://client.quack.host' : 'mailto:howdy@quack.host?subject=' . rawurlencode("Change the size of $server->name") }}" class="lv-legend-link">{{ $server->external_id ? 'Change size' : 'Write to us to change its size' }}</a></span>
