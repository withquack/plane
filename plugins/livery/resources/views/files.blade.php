{{-- Files (Pages/ServerFiles), as the drawing's: the folder on the left, the file open in it on the right, or the
     folder's own facts and buttons while none is. The first folder is drawn into the page; from there resources/js/files.js
     keeps it, asking the page's methods for each folder and file as it is opened. Below 1056px there is room for one
     panel: an open file takes the folder's place, and the folder's own panel stands under the list; the arrow back, or the
     phone's own Back, leads out of the file and up from the folder, and what came of a file that has closed is said over the
     list, in sight wherever that was left. On a phone nothing is dropped, so the strip is three
     buttons side by side. What is done to an open file stands under it there, where a thumb is, and wherever else its panel
     is too narrow for the buttons beside its name.

     The strip says how far what was dropped on it is, with a way to stop where Upload was, and what came of it after
     (resources/js/uploads.js).

     A file of YAML or JSON with a mistake in it says so over its text, with the line marked ($wrong). One that keeps the
     server from starting is said over the folder too, and so is that the files take all of its storage ($amiss), or almost
     ($storage), with what takes the most ($most), whose size is then in the list. Neither moves the list by itself (x-comes),
     and nothing in it moves by itself either: what is on its way up to the folder has its row from the start (rows).

     The buttons that change files are drawn only for whoever may use them; the methods check it again. While the server is
     suspended they stay where they are, out of use, and once it has ended they are gone, with the strip, and the first
     folder says until when it all is there and where to have it in one file ($has beside $may, $ends). --}}
@php
    use Illuminate\Support\HtmlString;
    use QuackHost\Livery\Pages\ServerFiles;

    use function Filament\Support\generate_href_html;

    $path = $first['path'];
    $open = $first['open'];
    $entries = $first['entries'] ?? [];
    $counted = fn (int $count, string $one) => number_format($count) . " $one" . ($count === 1 ? '' : 's');
    $count = $counted(count($entries), 'item');
    // Where what the browser doesn't take comes in: over SFTP, which Settings says how, and a world, where the server has them.
    $leads = fn (?string $url, string $words) => new HtmlString($url ? '<a ' . generate_href_html($url) . ' class="lv-link">' . $words . '</a>' : $words);
    $data = ['first' => $first, 'may' => $may, 'disk' => $disk, 'unzips' => $has['create'], 'amiss' => $amiss, 'storage' => $storage, 'most' => $most] + $about;
    $faulty = $amiss['path'] ?? null;
    $inIt = $faulty !== null && $open && implode('/', [...$path, $open['name']]) === $faulty;
    // What the script says of a folder, and of a file that is no text (files.js, facts and tells), from the first frame on.
    $folders = count(array_filter($entries, fn (array $entry) => $entry['kind'] === 'folder'));
    $inside = array_filter([$folders ? $counted($folders, 'folder') : '', count($entries) > $folders ? $counted(count($entries) - $folders, 'file') : '']);
    $says = match (true) {
        isset($first['trouble']) => '',
        ! $path => "$count at the top." . ($disk === '' ? '' : " $disk"),
        default => (implode(' and ', $inside) ?: 'Nothing') . ' in it.',
    };
    $tells = fn (array $file) => match ($file['kind']) {
        'big' => "$file[name] is $file[size]. The editor opens text up to $about[editLimit], so download it to read it.",
        'archive' => "$file[name] is an archive of $file[size]." . ($has['create'] ? ' Unzipped, ' . ($file['into'][1] ? "{$file['into'][0]} stands beside it." : "what is in it stands in {$file['into'][0]}/, beside it.") : ''),
        'sealed' => $has['create'] ? "$file[name] can't be unzipped here, as QuackPlane opens .zip and .tar.gz files. Unzip it on your computer, and upload it as a .zip. It is $file[size]." : "$file[name] is an archive of $file[size].",
        default => "$file[name] is not text, so it can't be opened here. It is $file[size].",
    };
    $other = $open && ! isset($open['text']);
    $full = $storage['room'] === 'none';
@endphp
<x-filament-panels::page>
    @assets
        @vite('plugins/livery/resources/js/files.js')
    @endassets

    <div class="lv-files" x-data="liveryFiles" wire:ignore data-answers x-on:keydown.window.ctrl.s.prevent="$refs.save?.click()" x-on:keydown.window.meta.s.prevent="$refs.save?.click()" x-on:livery-power.window="powered()" x-on:livery-settled.window="settled($event.detail)" x-on:livery-room.window="$event.detail.room === storage.room || looksAgain()">
        <script type="application/json" data-files>@json($data)</script>

        {{-- The folder --}}
        <section @class(['lv-panel', 'lv-files-folder', 'lv-files-away' => $open]) x-bind:class="{ 'lv-files-away': open }" aria-labelledby="folder-name">
            <div class="lv-panel-head" x-bind:class="{ 'lv-files-told': headed() }">
                <span class="lv-files-back" x-show="path.length" @if (! $path) x-cloak @endif>@include('livery::back', ['to' => 'the folder it is in', 'press' => 'back()'])</span>
                <h2 id="folder-name" class="lv-mono">/<template x-for="(step, depth) in path" :key="depth"><span class="lv-files-step" x-text="`${step}/`"></span></template>@foreach ($path as $step)<span class="lv-files-step" data-first-draw>{{ $step }}/</span>@endforeach</h2>
                <span class="lv-helper lv-files-count" role="status" x-bind:class="{ 'lv-wrong': headed() && here.wrong }" x-text="count()">{{ isset($first['trouble']) ? '' : $count }}</span>
                @if ($has['create'])
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-files-wide" @disabled(! $may['create']) x-on:click="create('folder')">New folder</button>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-files-wide" @disabled(! $may['create']) x-on:click="create('file')">New file</button>
                @endif
            </div>

            {{-- What of the files keeps the server from starting, for whoever may put that right, or that its storage is full, or
                 almost, and what came of making room. The press that opens a file is out of use while that is the one open, so
                 nothing in the folder moves as it is opened and left. --}}
            <x-livery::comes is="keeps()" :of="array_keys(array_filter(['cause' => $faulty !== null, 'room' => isset($amiss['full']) || $storage['room'] !== '']))">
                @if ($has['update'])
                    <div class="lv-files-amiss" data-about="cause">
                        <p>
                            <span class="lv-wrong">The server can't start, as <span class="lv-mono" x-text="amiss?.path">{{ $faulty }}</span> has a mistake in it.</span>
                            <span class="lv-secondary" x-text="amiss?.line ? `Line ${amiss.line} ${amiss.why}.` : ''">{{ isset($amiss['line']) ? "Line $amiss[line] $amiss[why]." : '' }}</span>
                        </p>
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" x-bind:aria-disabled="left.busy || right.busy || amiss?.path === openPath()" @if ($inIt) aria-disabled="true" @endif x-on:click="openAt(amiss.path)" x-text="`Open ${amiss?.path?.split('/').at(-1)}`">Open {{ basename((string) $faulty) }}</button>
                    </div>
                @endif
                @if ($has['remove'])
                    <div class="lv-files-amiss lv-files-most" data-about="room">
                        <div x-room>
                            <p class="lv-wrong" x-show="amiss?.full" x-text="amiss?.full" @if (! isset($amiss['full'])) x-cloak @endif>{{ $amiss['full'] ?? '' }}</p>
                            <p x-show="! amiss?.full" @isset($amiss['full']) x-cloak @endisset>Its storage is <span x-text="storage.room === 'none' ? 'full' : 'almost full'">{{ $full ? 'full' : 'almost full' }}</span>: <span x-text="storage.said">{{ $storage['said'] }}</span> in use. <span x-text="storage.room === 'none' ? 'The server' : 'Once it is full, the server'">{{ $full ? 'The server' : 'Once it is full, the server' }}</span> <span x-show="! storage.down" @if ($storage['down']) x-cloak @endif>is stopped, and </span>can't start until there is room.</p>
                        </div>
                        {{-- What takes the most is known a little later, so it is said last, and has the room of two folders until then: neither
                             the link nor what is under it moves once it is, nor as what is over it is shorter once the storage is full, or the server down. --}}
                        <div class="lv-files-swap lv-secondary" x-room>
                            <p>Delete what it can do without{!! $size ? ', or give the server <a href="' . e($size) . '" class="lv-link">a bigger size</a>' : '' !!}. <span x-text="most ?? 'Measuring what takes the most.'">{{ $most['says'] ?? 'Measuring what takes the most.' }}</span></p>
                            <p class="lv-files-unsaid" aria-hidden="true" x-show="most === null" @if ($most !== null) x-cloak @endif>Delete what it can do without{{ $size ? ', or give the server a bigger size' : '' }}. The most is in world/, 100 GiB, and old-backups/, 100 GiB.</p>
                        </div>
                    </div>
                @endif
            </x-livery::comes>
            @if ($has['remove'])
                <div class="lv-files-amiss" x-show="roomy" x-cloak>
                    <p class="lv-secondary" role="status" x-text="roomy"></p>
                </div>
            @endif

            @if ($has['create'])
                {{-- What it takes, until something is on its way up or has come of it, which is said in its place, or below 1056px
                     what came of a file that has closed. The spaces are in the words, as each part may have none. --}}
                <div x-bind:class="{ 'lv-files-told': told() }">
                    <div class="lv-files-drop" x-bind:class="{ 'lv-files-lit': dragging && may.create, 'lv-files-asks': ups.stands === 'asks' }">
                        <p class="lv-files-said">
                            <span x-bind:class="{ 'lv-files-unsaid': ups.stands || told() }"><span class="lv-files-mouse">Drop files here, up</span><span class="lv-files-finger">Files up</span> to {{ $upload }} each: bigger ones over {{ $leads($sftp, 'SFTP') }}{{ $worlds ? ', and worlds on Worlds' : '' }}.</span>
                            <span x-bind:class="{ 'lv-files-unsaid': told() && ups.stands !== 'asks' }">
                                {{-- How far they are and what came of them, in the room of all that can be said of that (uploads.js, room). --}}
                                <span class="lv-files-came">
                                    @foreach (range(0, 3) as $n)
                                        <span class="lv-files-unsaid" x-text="ups.room?.[{{ $n }}]"></span>
                                    @endforeach
                                    <span><span role="status"><span x-text="ups.says"></span><span class="lv-wrong" x-text="ups.lacks && ` ${ups.lacks}`"></span></span><span x-text="ups.far"></span><span x-show="ups.again" x-cloak> <button type="button" class="lv-link" x-text="ups.again" x-on:click="sendAgain()"></button>.</span></span>
                                </span>
                                {{-- And what was known at the press, which stays as they come. --}}
                                <span role="status" class="lv-wrong"><span x-text="ups.known"></span><span x-show="ups.turns" x-cloak> <span x-text="ups.turned"></span>: @if ($worlds)<span x-show="ups.turns === 'world'">a world comes in on {{ $leads($worlds, 'Worlds') }}, at any size, and anything else</span><span x-show="ups.turns !== 'world'" x-text="`send ${ups.turns}`"></span>@else<span x-text="`send ${ups.turns === 'them' ? 'them' : 'it'}`"></span>@endif over SFTP, from {{ $leads($sftp, 'Settings') }}.</span></span>
                            </span>
                            <span role="status" x-bind:class="{ 'lv-wrong': told()?.wrong }" x-text="told()?.text ?? ''"></span>
                        </p>
                        {{-- By a class, as with x-show they would go a frame later than Stop uploading comes, and the list would jump for it. --}}
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-second lv-files-phone" @disabled(! $may['create']) x-bind:class="{ 'lv-files-off': ['asks', 'going'].includes(ups.stands) }" x-on:click="create('folder')">New folder</button>
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-second lv-files-phone" @disabled(! $may['create']) x-bind:class="{ 'lv-files-off': ['asks', 'going'].includes(ups.stands) }" x-on:click="create('file')">New file</button>
                        {{-- One place for the two, as wide as the wider, so what stands beside them has as many lines with either. --}}
                        <span class="lv-files-send" x-show="ups.stands !== 'asks'">
                            <label @class(['lv-btn lv-btn-sm lv-btn-second', 'lv-btn-off' => ! $may['create']]) x-bind:class="{ 'lv-files-unsaid': ups.stands === 'going' }">
                                Upload
                                <input type="file" multiple class="fi-sr-only" @disabled(! $may['create']) x-on:change="chosen($event)" />
                            </label>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-second lv-files-unsaid" x-bind:class="{ 'lv-files-unsaid': ups.stands !== 'going' }" x-on:click="$store.liveryUploads.stop(about.server)">Stop uploading</button>
                        </span>
                        <span class="lv-buttons" x-show="ups.stands === 'asks'" x-cloak x-question>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-main" x-on:click="$store.liveryUploads.sendMany()">Upload them</button>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" x-on:click="$store.liveryUploads.leaveMany()">Cancel</button>
                        </span>
                    </div>
                </div>
            @endif

            <div class="lv-files-row lv-files-th" aria-hidden="true">
                <span>Name</span>
                <span>Size</span>
                <span>Modified</span>
            </div>

            {{-- What a row being opened says in the place of its size, for a screen reader, which hears nothing inside a button. --}}
            <p role="status" class="fi-sr-only" x-text="opening()"></p>

            <div class="lv-files-list" x-ref="list">
                @if ($may['create'])
                    {{-- A new file or folder, named where it will stand. --}}
                    <form class="lv-files-new" novalidate x-show="creating" x-cloak x-question x-on:submit.prevent="make()">
                        <label for="new-name" class="lv-label" x-text="creating === 'folder' ? 'Folder name' : 'File name, such as motd.txt'">File name</label>
                        <div class="lv-files-line">
                            <input id="new-name" class="lv-field lv-mono" x-ref="newName" x-model="newName" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="new-name-fault" x-bind:aria-invalid="nameFault ? 'true' : 'false'" x-on:input="nameFault = ''" />
                            <button type="submit" class="lv-btn lv-btn-sm lv-btn-main" x-bind:aria-disabled="left.busy">Create</button>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" x-on:click="stopCreating()">Cancel</button>
                        </div>
                        <p id="new-name-fault" class="lv-hint lv-wrong" x-show="nameFault" x-text="nameFault"></p>
                    </form>
                @endif

                <div class="lv-files-trouble" role="alert" x-show="trouble" @if (! isset($first['trouble'])) x-cloak @endif>
                    <p class="lv-wrong" x-text="trouble">{{ $first['trouble'] ?? '' }}</p>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-second" x-on:click="again()" x-bind:aria-disabled="left.busy">Try again</button>
                </div>

                <button type="button" class="lv-files-row lv-files-up" data-opening="folder-answer" x-show="path.length" @if (! $path) x-cloak @endif x-on:click="up()">
                    <span class="lv-mono">../</span>
                    <span x-text="isOpening('..') ? 'Opening' : ''"></span>
                </button>

                {{-- The first folder is drawn here, before the script runs, and kept by it from then on. What isn't there yet, or no more, can't be opened. --}}
                <template x-for="entry in rows().slice(0, shown)" :key="keyOf(entry)">
                    <button
                        type="button"
                        class="lv-files-row lv-opens"
                        data-opening="folder-answer"
                        aria-controls="chosen"
                        x-bind:aria-current="isOpen(entry) ? 'true' : null"
                        x-bind:aria-disabled="entry.coming || entry.gone ? 'true' : null"
                        x-bind:disabled="entry.kind !== 'folder' && ! may.read"
                        x-on:click="choose(entry)"
                        x-on:pointerenter="near(entry)"
                        x-on:pointerleave="far()"
                    >
                        <span class="lv-mono" x-text="entry.kind === 'folder' ? `${entry.name}/` : entry.name"></span>
                        <span x-text="sizeOf(entry)"></span>
                        <span x-text="entry.modified"></span>
                    </button>
                </template>
                <div data-first-draw>
                    @foreach (array_slice($entries, 0, ServerFiles::ROWS) as $entry)
                        <div class="lv-files-row lv-opens" @if ($open && $open['name'] === $entry['name']) aria-current="true" @endif>
                            <span class="lv-mono">{{ $entry['name'] }}{{ $entry['kind'] === 'folder' ? '/' : '' }}</span>
                            <span>{{ $entry['size'] ?: $most['sizes'][implode('/', [...$path, $entry['name'], ''])] ?? '' }}</span>
                            <span>{{ $entry['modified'] }}</span>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="lv-files-row" x-show="rows().length > shown" x-cloak x-on:click="shown += {{ ServerFiles::ROWS }}">
                    <span x-text="`Show more: ${(rows().length - shown).toLocaleString('en-US')} left`"></span>
                </button>
                <p class="lv-panel-line" x-show="! rows().length && ! creating && ! trouble" @if ($entries || isset($first['trouble'])) x-cloak @endif>This folder is empty.</p>
            </div>
        </section>

        {{-- The open file, or else the folder the reader is in: by key right after the open file's row (resources/js/beside.js) --}}
        <section id="chosen" @class(['lv-panel', 'lv-files-side', 'lv-files-near' => $open || $path]) x-bind:class="{ 'lv-files-near': open || path.length }" aria-labelledby="side-name">
            <div class="lv-panel-head">
                <span class="lv-files-back" x-show="open" @if (! $open) x-cloak @endif>@include('livery::back', ['to' => 'the folder', 'press' => 'back()'])</span>
                <h2 id="side-name" @class(['lv-mono' => $open || $path]) x-bind:class="{ 'lv-mono': open || path.length }" x-text="title()">{{ $open['name'] ?? ($path ? end($path) . '/' : 'Server files') }}</h2>
                <span @class(['lv-files-state', 'lv-files-keeps' => isset($open['text'])]) x-bind:class="{ 'lv-files-keeps': isText() }">
                    <span class="lv-files-room" aria-hidden="true">Saved at<br class="lv-files-narrow" /> 00:00</span>
                    <span class="lv-helper" x-show="dirty() && ! right.says" x-cloak>Edited</span>
                    <span role="status" class="lv-helper lv-files-says" x-bind:class="{ 'lv-files-does': right.says }" x-text="doing() || (dirty() ? '' : savedAt)"></span>
                </span>
                <span class="lv-buttons" x-show="(open || path.length) && ! renaming && ! asking" @if (! $open && ! $path) x-cloak @endif>
                    @if ($has['update'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-files-beside" @disabled(! $may['update']) x-bind:aria-disabled="right.busy || !! news?.gone" x-on:click="startRename()">Rename</button>
                    @endif
                    @if ($may['read'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-files-beside" x-show="open || may.pack" @if (! $open && ! $may['pack']) x-cloak @endif x-bind:aria-disabled="right.busy" x-on:click="download()">Download</button>
                    @endif
                    @if ($has['remove'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-files-beside" @disabled(! $may['remove']) x-bind:aria-disabled="right.busy || !! news?.gone" x-on:click="asking = 'delete'">Delete</button>
                    @endif
                    @if ($has['update'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-main" x-ref="save" x-show="isText()" @if (! $open || $other) x-cloak @endif aria-disabled="true" x-bind:aria-disabled="! savable() || right.busy" x-on:click="save()">Save</button>
                    @endif
                </span>
            </div>

            @if ($may['update'])
                {{-- A new name, asked under the head that names what is renamed. --}}
                <form class="lv-files-rename" novalidate x-show="renaming" x-cloak x-question x-on:submit.prevent="rename()">
                    <label for="rename" class="lv-label">New name</label>
                    <div class="lv-files-line">
                        <input id="rename" class="lv-field lv-mono" x-ref="rename" x-model="renamed" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="rename-fault" x-bind:aria-invalid="renameFault ? 'true' : 'false'" x-on:input="renameFault = ''" />
                        <button type="submit" class="lv-btn lv-btn-sm lv-btn-main" x-bind:aria-disabled="right.busy">Rename</button>
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" x-on:click="stopRenaming()">Cancel</button>
                    </div>
                    <p id="rename-fault" class="lv-hint lv-wrong" x-show="renameFault" x-text="renameFault"></p>
                </form>
            @endif

            {{-- Asked in place, where the reader's eyes already are. --}}
            <div class="lv-files-ask" role="alert" x-show="asking" x-cloak x-question>
                <p x-text="question()"></p>
                <span class="lv-buttons">
                    @if ($may['remove'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-main" x-show="asking === 'delete'" x-bind:aria-disabled="right.busy" x-on:click="remove()" x-text="`Delete ${title()}`"></button>
                    @endif
                    @if ($may['update'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-main" x-show="asking === 'leave'" x-bind:aria-disabled="right.busy" x-on:click="saveAndGo()">Save and go on</button>
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-second" x-show="asking === 'leave'" x-on:click="discardAndGo()">Discard changes</button>
                    @endif
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" x-on:click="stay()">Cancel</button>
                </span>
            </div>

            {{-- What is wrong in the open file, with the line it is on, for as long as it is; and what came of putting it right, or that it is, where that came by itself.
                 It is there or not by a class, in the same frame as its words. --}}
            <div @class(['lv-files-amiss', 'lv-files-off' => ! $wrong]) x-show="! asking" x-bind:class="{ 'lv-files-off': ! faultWords() }">
                <p role="status" x-bind:class="{ 'lv-wrong': mistake(), 'lv-secondary': ! mistake() }" x-text="faultWords()" class="{{ $wrong ? 'lv-wrong' : '' }}">{{ $wrong['says'] ?? '' }}</p>
                <button type="button" @class(['lv-btn lv-btn-sm lv-btn-second', 'lv-files-off' => ! isset($wrong['line'])]) x-bind:class="{ 'lv-files-off': ! mistake()?.line }" x-on:click="goToLine()" x-text="`Go to line ${mistake()?.line}`">Go to line {{ $wrong['line'] ?? '' }}</button>
                @if ($starts)
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-main lv-files-start lv-files-off" x-bind:class="{ 'lv-files-off': mistake() || mended !== 'The server can start again.' }" x-bind:aria-disabled="right.busy" x-on:click="start()">Start</button>
                @endif
            </div>

            {{-- Why the open file couldn't be saved, renamed or deleted, over its text. --}}
            <p class="lv-files-fault lv-wrong" role="alert" x-show="isText() && here.wrong" x-cloak x-text="here.text"></p>

            <div class="lv-panel-body lv-secondary" x-show="! open" @if ($open) x-cloak @endif>
                <p x-text="facts()" x-show="facts()" @if ($says === '') x-cloak @endif>{{ $says }}</p>

                @if ($ends !== null)
                    <div class="lv-files-moving" x-show="! path.length" @if ($path) x-cloak @endif>
                        <p>Everything here is deleted on {{ $ends }}. @if ($backups)A backup holds all of it in one file: download one on <a {{ \Filament\Support\generate_href_html($backups) }} class="lv-link">Backups</a>.@else Download what you want to keep.@endif</p>
                    </div>
                @endif

                @if ($moving !== null)
                    <div class="lv-files-moving" x-show="! path.length" @if ($path) x-cloak @endif>
                        <p>Moving in from another host?</p>
                        <p>{{ $moving }}</p>
                    </div>
                @endif

                <p>The editor opens text files up to {{ $edit }}: configs, properties, JSON and logs.</p>
                {{-- The answer to Download or Unzip, and of a row that couldn't be opened, at the foot, where its room is not missed. --}}
                <p id="folder-answer" class="lv-answer" role="status" x-bind:class="{ 'lv-wrong': aside().wrong }" x-text="aside().text">{{ $first['missing'] ?? '' }}</p>
            </div>

            <div class="lv-panel-body lv-secondary" x-show="open && ! isText()" @if (! $other) x-cloak @endif>
                <p x-text="tells()">{{ $other ? $tells($open) : '' }}</p>
                <div class="lv-buttons lv-files-does">
                    @if ($has['create'])
                        <button type="button" class="lv-btn lv-btn-main" x-show="open?.kind === 'archive'" @if (! $other || $open['kind'] !== 'archive') x-cloak @endif @disabled(! $may['create']) x-bind:aria-disabled="right.busy" x-on:click="unzip()">Unzip here</button>
                    @endif
                    @if ($may['read'])
                        <button type="button" class="lv-btn lv-btn-second" x-on:click="download()">Download</button>
                    @endif
                </div>
                <p class="lv-answer" role="status" x-bind:class="{ 'lv-wrong': here.wrong }" x-text="here.text"></p>
            </div>

            {{-- The text, and what somebody else has done to it meanwhile, in one height (files.css). --}}
            <div class="lv-editor-room" x-show="isText()" x-bind:class="{ 'lv-editor-under': onTop }" @if (! isset($open['text'])) x-cloak @endif>
                {{-- Colored, and drawn over a textarea whose own text is clear, so typing is the browser's own. --}}
                <div class="lv-editor" x-ref="editor">
                    <div class="lv-editor-theirs" x-ref="theirs" aria-hidden="true"></div>
                    <div class="lv-editor-mark" x-ref="mark" aria-hidden="true" hidden><pre></pre></div>
                    <textarea
                        x-ref="text"
                        x-model="draft"
                        wrap="off"
                        spellcheck="false"
                        autocapitalize="off"
                        autocomplete="off"
                        @readonly(! $may['update'])
                        x-bind:aria-label="open ? `Contents of ${open.name}` : 'Contents'"
                        x-on:input="typed()"
                        x-on:scroll="scrolled()"
                    ></textarea>
                    <pre x-ref="paint" aria-hidden="true"></pre>
                    <div class="lv-editor-gutter" aria-hidden="true"><pre x-ref="gutter"></pre></div>
                </div>

                {{--
                    What somebody else has done to the open file since it was opened (news.js): who, when and to which lines, then what
                    that means for what its reader has typed, with a press that leads to those lines one after another. Where both
                    changed the same line, both are under it, of many such lines the first in sight and the rest scrolled to there, and
                    the press takes the other's. It is there from the first frame, with nothing in it and no room taken, so what it says
                    is read out as it comes.

                    It takes its room from the last of the lines in sight, so nothing moves as it comes. Only for somebody who types below
                    1056px it is over the text, and stays in sight under the bar (files.js, steady). Its parts are shown by a class, not by
                    x-show, which does it a frame later: the line they type in would jump meanwhile.
                --}}
                <div class="lv-files-news" x-bind:class="{ 'lv-files-says-so': said() }">
                    <p role="status"><span><span x-text="said()?.says"></span> <span class="lv-secondary" x-text="said()?.means"></span></span></p>
                    <dl class="lv-pairs lv-files-off" x-bind:class="{ 'lv-files-off': ! both().length }">
                        <template x-for="row in both()" x-bind:key="row.name">
                            <div>
                                <dt x-text="row.name"></dt>
                                <dd x-bind:class="row.none ? 'lv-helper' : 'lv-mono'" x-text="row.none || row.text"></dd>
                            </div>
                        </template>
                    </dl>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-second lv-files-off" x-bind:class="{ 'lv-files-off': ! said() || both().length || ! nextMark() }" x-on:click="goToMark()" x-text="`Go to line ${nextMark()}`"></button>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-second lv-files-off" x-bind:class="{ 'lv-files-off': ! both().length }" x-on:click="useTheirs()" x-text="uses()"></button>
                </div>
            </div>

            {{-- What is done to the open file or folder, where its panel is narrow: under it, so its name has the head to itself. --}}
            @if ($has['update'] || $may['read'] || $has['remove'])
                <div class="lv-files-foot" x-show="(open || path.length) && ! renaming && ! asking" @if (! $open && ! $path) x-cloak @endif>
                    @if ($has['update'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-second" @disabled(! $may['update']) x-bind:aria-disabled="right.busy || !! news?.gone" x-on:click="startRename()">Rename</button>
                    @endif
                    @if ($may['read'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-second" x-show="open ? isText() : may.pack" @if ($open ? $other : ! $may['pack']) x-cloak @endif x-bind:aria-disabled="right.busy" x-on:click="download()">Download</button>
                    @endif
                    @if ($has['remove'])
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-second" @disabled(! $may['remove']) x-bind:aria-disabled="right.busy || !! news?.gone" x-on:click="asking = 'delete'">Delete</button>
                    @endif
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
