<?php

namespace QuackHost\Livery\Pages;

use App\Enums\SubuserPermission;
use App\Exceptions\Http\Server\FileSizeTooLargeException;
use App\Exceptions\Repository\FileNotEditableException;
use App\Facades\Activity;
use App\Filament\Server\Pages\Settings;
use App\Filament\Server\Resources\Files\FileResource;
use App\Filament\Server\Resources\Files\Pages\DownloadFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\File;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Closure;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Tables\Table;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Livewire\Attributes\Async;
use Livewire\Attributes\Renderless;
use QuackHost\Livery\FileNews;
use QuackHost\Livery\Fix;
use QuackHost\Livery\Game;
use QuackHost\Livery\Held;
use QuackHost\Livery\Mistake;
use QuackHost\Livery\People;
use QuackHost\Livery\Power;
use QuackHost\Livery\Standing;
use QuackHost\Livery\Storage;
use QuackHost\Livery\SweepDownload;
use QuackHost\Livery\Whose;

/**
 * Files, as the drawing has it (drawings/plane, servers/[id]/files.astro in design): the folder on the left, the file
 * open in it on the right, or the folder's own facts and buttons while none is. A folder opens in place and a file
 * beside it, so the page is drawn once, with its first folder in it, and the rest is asked for by the script
 * (resources/js/files.js): each method below answers one press, with what it asked for or why not, in words.
 *
 * What a name leads to is settled here: text the editor opens, text too big for it, an archive that unzips, or a file
 * to download. Every method checks what the reader may do, whatever the page showed them, and Wings keeps every path
 * inside the server's own folder. LiveryProvider puts this in Pelican's page's place, and ServerFileEditor, the same
 * screen with a file open, in its editor's.
 *
 * While the server is suspended its files are read and downloaded, and what changes them is out of use. One that has
 * ended has nothing left to change, so those buttons are gone (Standing).
 *
 * Where one of them, or all they take, keeps the server from starting (Fix), it is said here as well, and put right here.
 * So is that they are about to take all there is (Storage), and in both what takes the most. A file that has a mistake in
 * it says so over its text, whatever reads it (Mistake): the first frame from here, and the script from then on.
 *
 * A file has more than one who may change it, and the server as well. So the page looks at the open one now and then
 * (meanwhile), and one that isn't any more as the page had it isn't saved over: what it is now is the answer (FileNews).
 *
 * The server's own software is here too (Game::startsBy). It runs on without it, and can't start once it is stopped, so
 * deleting it says first what it is and what brings it back; and it keeps the name it is started by.
 */
class ServerFiles extends ListFiles
{
    /** The largest file the editor opens. Logs grow past it; they download. */
    public const EDIT = 512 * 1024;

    /** How many of a folder's rows are drawn, and added by Show more: a world's folder of regions has thousands. */
    public const ROWS = 500;

    /** How long a press waits for Wings to pack or unpack, in seconds: less than the minute Fly keeps a request open. */
    private const WAIT = 45;

    /** What nobody may do to the files of a suspended server, an ended one, or one that something longer holds (Held), whatever they may otherwise. */
    private const CHANGES = [SubuserPermission::FileCreate, SubuserPermission::FileUpdate, SubuserPermission::FileDelete];

    /** What QuackPlane keeps in a server's folder for a while, which the list leaves out: what a download is packed in, or a world on its way in. */
    public const OWN = '.quackplane-';

    /** @var string[] what plugins have there for a while under another name, whole */
    public static array $kept = [];

    /** @var ?string[] the kinds of archive that are unzipped here, by their MIME types, as a plugin that looks through each first may know some alone: null for every kind Wings knows */
    public static ?array $unzips = null;

    /** The folders a download is packed in on the server, which SweepDownload deletes. */
    public const PACKED = self::OWN . 'download-';

    /** Endings an archive's name loses to give its folder's. */
    private const ARCHIVES = '/\.(zip|rar|7z|tar|tgz|tbz2?|txz|tar\.(gz|bz2|xz|zst|br|lz4|lz|sz)|mcworld|mcpack|mrpack)$/i';

    /** Endings of one file packed by itself, as Minecraft's old logs are: it unpacks to its name without them. */
    private const PACKED_ALONE = '/\.(gz|bz2|xz|zst|br|lz4|lz|sz)$/i';

    /** @var list<Closure(Server): string|Htmlable|null> what plugins say of moving a server in from another host, over its files, to whoever is logged in */
    private static array $moves = [];

    protected string $view = 'livery::files';

    /** @var array<string, mixed> what the page opens on, read once, as it is first drawn */
    protected array $first = [];

    /** @param Closure(Server): (string|Htmlable|null) $moves nothing where it has nothing to say of it */
    #[Unexposed]
    public static function movesFrom(Closure $moves): void
    {
        self::$moves[] = $moves;
    }

    public function mount(): void
    {
        parent::mount();

        // While the machine is known not to answer, as Pelican keeps for 15 seconds, the page doesn't wait for it.
        $this->first = ['path' => self::steps($this->path), 'open' => null]
            + ($this->server()->node->isUnreachable() ? $this->silent() : $this->listing($this->path));
    }

    /** Whoever may read the server's files, also while it is suspended, or held (Held), where Pelican closes its page. */
    #[Unexposed]
    public static function canAccess(array $parameters = []): bool
    {
        $server = Filament::getTenant();

        return Standing::of($server) || Held::of($server)
            ? (Standing::keeps($server, 'files') || Held::keeps($server, 'files')) && user()?->can(SubuserPermission::FileRead, $server)
            : FileResource::canAccess();
    }

    #[Unexposed]
    public static function authorizeResourceAccess(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** Pelican's list is not drawn, so its table is left without columns, and asks Wings for nothing. */
    public function table(Table $table): Table
    {
        return $table->query(fn () => File::none());
    }

    /** Filament's own events for a list: the script brings the folder up to date after an upload, so this does nothing. */
    public function refreshAfterUpload(): void {}

    /* What is pressed ---------------------------------------------------------------------------------------------- */

    /**
     * What is in a folder.
     *
     * @return array{entries?: array<int, array<string, mixed>>, trouble?: string, gone?: bool}
     */
    #[Async]
    #[Renderless]
    public function look(string $path): array
    {
        $this->allow(SubuserPermission::FileRead);

        return $this->listing($path);
    }

    /**
     * A file's text, with what a mistake in it comes to and the mark of how it is now (FileNews), or why the editor doesn't
     * open it.
     *
     * @return array{text?: string, comes?: string, mark?: string, kind?: string, trouble?: string, gone?: bool}
     */
    #[Async]
    #[Renderless]
    public function read(string $path): array
    {
        $this->allow(SubuserPermission::FileReadContent);
        [$known, $at] = [FileNews::known(), now()];

        try {
            $raw = (string) $this->wings()->getContent($path, $this->editLimit());
        } catch (FileSizeTooLargeException) {
            return ['kind' => 'big'];
        } catch (FileNotFoundException|FileNotEditableException) {
            return ['gone' => true, 'trouble' => basename($path) . ' is not there any more.'];
        } catch (ConnectionException|RequestException $exception) {
            return $this->silent($exception);
        }

        // Wings tells text by a file's first bytes, so one that only starts as text is found out here.
        $text = convert_to_utf8($raw);
        if (str_contains($text, "\0")) {
            return ['kind' => 'other'];
        }

        Activity::event('server:file.read')->property('file', ltrim(self::clean($path), '/'))->log();

        return ['text' => $text, 'comes' => Mistake::comesOf($this->server(), self::clean($path)), 'mark' => FileNews::mark($raw, $known, $at)];
    }

    /**
     * What has come of the open file since the page had it (FileNews): the page asks by itself, so where there is no answer
     * nothing is said of it, and it asks again.
     *
     * @return array<string, mixed>
     */
    #[Async]
    #[Renderless]
    public function meanwhile(string $path, string $mark): array
    {
        $this->allow(SubuserPermission::FileReadContent);
        if ($this->server()->node->isUnreachable()) {
            return [];
        }

        try {
            $news = $this->told($path, FileNews::since($this->server(), self::clean($path), $mark, $this->editLimit()));

            return array_intersect_key($news, ['gone' => 0, 'named' => 0, 'text' => 0]) ? $news + $this->changed() : $news;
        } catch (ConnectionException|RequestException) {
            return [];
        }
    }

    /**
     * What is in the editor, into its file, unless that isn't as the page had it any more (mark): then what has come of it is
     * the answer, for the page to put the two together and save it again. One at a time, or two would find it as it was.
     *
     * @return array<string, mixed> size, modified, at and mark, or trouble, or what has come of it
     */
    #[Renderless]
    public function save(string $path, string $text, string $mark = ''): array
    {
        $this->allow(SubuserPermission::FileUpdate);
        $not = basename($path) . " wasn't saved";
        $busy = ['trouble' => "$not: something is writing to it right now. Try again in a moment."];

        try {
            return $this->attempt($not, fn () => Cache::lock("livery.file.{$this->server()->id}." . md5(self::clean($path)), 60)->block(10, function () use ($path, $text, $mark, $busy) {
                $news = $this->before($path, $text, $mark);
                if ($news) {
                    return isset($news['busy']) ? $busy : $news;
                }
                $this->write($path, $text);

                return ['size' => self::bytes(strlen($text)), 'modified' => self::when(now()), 'at' => $this->now(), 'mark' => FileNews::mark($text)];
            }));
        } catch (LockTimeoutException) {
            return $busy;
        }
    }

    /**
     * A new file or folder, in the folder that is open.
     *
     * @return array{entries?: array<int, array<string, mixed>>, fault?: string, trouble?: string}
     */
    #[Renderless]
    public function add(string $path, string $name, bool $folder): array
    {
        $this->allow(SubuserPermission::FileCreate);
        $name = trim($name);

        return $this->attempt("$name wasn't made", function () use ($path, $name, $folder) {
            if ($fault = $this->nameWrong($path, $name, $folder)) {
                return ['fault' => $fault];
            }

            if ($folder) {
                $this->send('post', 'create-directory', ['name' => $name, 'path' => self::clean($path)]);
                Activity::event('server:file.create-directory')->property(['directory' => self::clean($path), 'name' => $name])->log();
            } else {
                $this->write("$path/$name", '');
            }

            return $this->listing($path);
        });
    }

    /** @return array{entries?: array<int, array<string, mixed>>, comes?: string, fault?: string, trouble?: string} */
    #[Renderless]
    public function rename(string $path, string $from, string $to, bool $folder): array
    {
        $this->allow(SubuserPermission::FileUpdate);
        [$from, $to] = [self::one($from), trim($to)];

        return $this->attempt("$from wasn't renamed", function () use ($path, $from, $to, $folder) {
            if ($from !== $to) {
                if ($fault = $this->starts("$path/$from") ? 'The server is started by this name, so it stays.' : $this->nameWrong($path, $to, $folder)) {
                    return ['fault' => $fault];
                }

                $files = [['to' => $to, 'from' => $from]];
                $this->wings()->renameFiles(self::clean($path), $files);
                Activity::event('server:file.rename')->property('directory', self::clean($path))->property('files', $files)
                    ->property('to', $to)->property('from', $from)->log();
            }

            return $this->listing($path) + ($folder ? [] : ['comes' => Mistake::comesOf($this->server(), self::clean("$path/$to"))]);
        });
    }

    /** @return array{entries?: array<int, array<string, mixed>>, trouble?: string} */
    #[Renderless]
    public function remove(string $path, string $name): array
    {
        $this->allow(SubuserPermission::FileDelete);
        $name = self::one($name);

        return $this->attempt("$name wasn't deleted", function () use ($path, $name) {
            $this->wings()->deleteFiles(self::clean($path), [$name]);
            Activity::event('server:file.delete')->property('directory', self::clean($path))->property('files', $name)->log();
            // It can't start without that, and says so from now on (changed()).
            if ($this->starts("$path/$name")) {
                Fix::look($this->server(), again: true);
            }

            return $this->listing($path);
        });
    }

    /**
     * An archive, unzipped into a folder of its name beside it; a file packed by itself, into itself. A big one takes a while,
     * so it runs beside whatever its reader does meanwhile, as packing does.
     *
     * @return array{entries?: array<int, array<string, mixed>>, said?: string, trouble?: string}
     */
    #[Async]
    #[Renderless]
    public function unzip(string $path, string $name): array
    {
        $this->allow(SubuserPermission::FileCreate);
        $name = self::one($name);
        [$into, $alone] = self::unpacked($name);
        $path = self::clean($path);

        return $this->attempt("$name wasn't unzipped", function () use ($path, $name, $into, $alone) {
            if ($this->has($path, $into)) {
                return ['trouble' => "$into is here already, where this unzips to. Rename it first, and unzip again."];
            }

            // Wings unpacks an archive into the folder it is told to look for it from, so it is told of a new one.
            if (!$alone) {
                $this->send('post', 'create-directory', ['name' => $into, 'path' => $path]);
            }

            try {
                $answered = $this->patiently('decompress', $alone
                    ? ['root' => $path, 'file' => $name]
                    : ['root' => join_paths($path, $into), 'file' => "../$name"]);
            } catch (RequestException $exception) {
                if (!$alone) {
                    rescue(fn () => $this->wings()->deleteFiles($path, [$into]));
                }
                if (self::full($exception)) {
                    throw $exception;
                }
                // A plugin that looks after what is unzipped says why in words of its own.
                if (is_string($why = $exception->response->json('why'))) {
                    return ['trouble' => $why];
                }
                report($exception);

                return ['trouble' => "$name couldn't be unzipped: it is damaged, or not an archive QuackPlane can open."];
            }

            Activity::event('server:file.decompress')->property('directory', $path)->property('file', $name)->log();
            $shown = $alone ? "as $into" : "into $into/";

            return ['said' => $answered ? "Unzipped $name $shown at {$this->now()}." : "$name is big, so it is still being unzipped $shown. It goes on without this page."]
                + $this->listing($path);
        });
    }

    /**
     * A folder to download: packed as a .zip on the server, in a hidden folder of its own that goes half an hour later,
     * as a download can't be begun by then.
     *
     * @return array{url?: string, trouble?: string}
     */
    #[Async]
    #[Renderless]
    public function pack(string $path, string $name): array
    {
        $this->allow(SubuserPermission::FileReadContent);
        $this->allow(SubuserPermission::FileArchive);
        $name = self::one($name);
        $path = self::clean($path);
        $mark = self::PACKED . Str::lower(Str::random(8));

        return $this->attempt("$name/ wasn't packed", function () use ($path, $name, $mark) {
            SweepDownload::later($this->server(), $path, $mark);

            if (!$this->patiently('compress', ['root' => $path, 'files' => [$name], 'name' => $mark, 'extension' => 'zip'])) {
                // A suspended server lets nobody in over SFTP.
                $other = Standing::of($this->server()) ? '' : ', or copy it over SFTP, from Settings';

                return ['trouble' => "$name/ is too big to pack while you wait. A backup has all of it in one file to download$other."];
            }

            // Wings names a download after its file, so the file takes the folder's name, in a folder of its own.
            $this->wings()->renameFiles($path, [['from' => "$mark.zip", 'to' => "$mark/$name.zip"]]);

            return ['url' => DownloadFiles::getUrl(['path' => ltrim(join_paths($path, $mark, "$name.zip"), '/')])];
        });
    }

    /**
     * Files are another than they were, by a press here or an upload: they take more or less of its storage, and what kept
     * the server from starting may be over by it, or a mistake may be left, for this page to say, and for its head. Where
     * that is anything but its files as such, a mod for one, it is the head that looks, as it takes longer.
     *
     * @return array{disk: string, storage: array<string, mixed>, amiss: array<string, mixed>|null}
     */
    #[Renderless]
    public function changed(): array
    {
        $this->allow(SubuserPermission::FileRead);
        $server = $this->server();
        cache()->forget("servers.$server->uuid.resources");
        // What the change put right may be known by now, and the head still has it.
        $stands = Fix::stands($server);
        $here = $stands && $this->amiss() !== null;
        if ($here) {
            Fix::look($server, again: true);
        }
        if ($here || (!$stands && Fix::of($server) !== null)) {
            $this->dispatch('livery-mends');
        } elseif ($stands || $server->retrieveStatus()->isStartable()) {
            // Or it put something there.
            $this->dispatch('livery-changed');
        }

        return ['disk' => $this->inUse(), 'storage' => $this->storage(), 'amiss' => $this->amiss()];
    }

    /**
     * What takes the most of a storage that is full, or almost is (Storage::most). The page asks for it once it is there, as
     * the machine may take some seconds to add it all up.
     *
     * @return array{says: string, sizes: array<string, string>}
     */
    #[Async]
    #[Renderless]
    public function most(): array
    {
        $this->allow(SubuserPermission::FileDelete);

        return Storage::most($this->server(), ask: true) ?? ['says' => '', 'sizes' => []];
    }

    /* What the page shows ------------------------------------------------------------------------------------------ */

    /** Where another plugin's screen of a server is, by its word in the address, where the panel has it and the reader may open it: Worlds, where a world comes in at any size. */
    public static function screen(string $word, Server $server): ?string
    {
        $screen = array_find(Filament::getPanel('server')->getPages(), fn (string $page) => $page::getSlug() === $word && $page::canAccess());

        return $screen ? $screen::getUrl(panel: 'server', tenant: $server) : null;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // Drawn again, as a copy of the page shown later is (fresh.blade.php), it is the script that asks for the folder.
        if ($this->first === []) {
            $this->dispatch('livery-files-again');
        }

        $server = $this->server();
        $standing = Standing::of($server);
        $may = [
            'create' => $this->may(SubuserPermission::FileCreate),
            'update' => $this->may(SubuserPermission::FileUpdate),
            'remove' => $this->may(SubuserPermission::FileDelete),
            'read' => $this->may(SubuserPermission::FileReadContent),
            'pack' => $this->may(SubuserPermission::FileReadContent) && $this->may(SubuserPermission::FileArchive),
        ];
        $mine = $server->owner_id === user()?->id;
        $held = Held::of($server) !== null;
        $storage = $this->storage();
        $amiss = $this->amiss();

        return [
            'first' => $this->first + ['path' => [], 'open' => null, 'entries' => []],
            'wrong' => $this->wrong($amiss),
            // The day the files of one that has ended are deleted, and where one file with all of them is, if a backup was taken.
            'ends' => $standing?->ended ? $standing->until : null,
            'backups' => $standing?->ended ? Standing::backups($server) : null,
            'moving' => $standing || $held ? null : $this->moving($mine),
            'upload' => self::bytes($server->node->upload_size * 1024 * 1024),
            // How what is bigger comes in, for whoever has a login for it, though a suspended server lets nobody in; and a world.
            'sftp' => !$standing && !$held && $this->may(SubuserPermission::FileSftp) ? Settings::getUrl() . '#sftp' : null,
            'worlds' => self::screen('worlds', $server),
            'edit' => self::bytes($this->editLimit()),
            'disk' => $this->inUse(),
            'storage' => $storage,
            // What is known of it already: the script asks for the rest.
            'most' => $storage['room'] === '' ? null : Storage::most($server),
            'amiss' => $amiss,
            // Where its owner gives it more storage.
            'size' => $mine ? Settings::getUrl() . '#size' : null,
            'starts' => $this->given(SubuserPermission::ControlStart),
            'about' => [
                'server' => $server->uuid,
                'base' => parse_url(ListFiles::getUrl(), PHP_URL_PATH),
                'download' => parse_url(DownloadFiles::getUrl(['path' => '-']), PHP_URL_PATH),
                'uploadLimit' => $server->node->upload_size * 1024 * 1024,
                'editLimit' => self::bytes($this->editLimit()),
                // What the server is started by, and what is said of it before it is deleted.
                'starts' => Game::startsBy($server),
                'again' => Whose::changes(user(), $server) ? 'Set up again, in Settings, brings it back.' : People::name($server->user) . ' can bring it back, in Settings.',
            ],
            'may' => $may,
            // What is drawn: a suspended server's buttons for changes stay where they were, out of use until it is back, and so
            // do those of one that is held.
            'has' => $held || ($standing && !$standing->ended) ? [
                'create' => $this->given(SubuserPermission::FileCreate),
                'update' => $this->given(SubuserPermission::FileUpdate),
                'remove' => $this->given(SubuserPermission::FileDelete),
            ] + $may : $may,
        ];
    }

    /** Whether something at the top of a server's files is QuackPlane's for a while, and none of its people's. */
    #[Unexposed]
    public static function isOurs(string $name): bool
    {
        return str_starts_with($name, self::OWN) || in_array(rtrim($name, '/'), self::$kept, true);
    }

    /** How whoever comes from another host brings what they have, for a game that has worlds and plugins to bring; else that is its owner's to do. */
    private function moving(bool $mine): string|Htmlable|null
    {
        foreach (self::$moves as $moves) {
            if (($says = $moves($this->server())) !== null) {
                return $says;
            }
        }

        return $mine && str_starts_with(Game::name($this->server()), 'Minecraft')
            ? new HtmlString('Upload your worlds, plugins and configs here, or have us move them for you, for free: <a href="https://discord.gg/asMbYVQkWA" class="lv-link">ask in our Discord flock</a>.')
            : null;
    }

    /** The folder's path heads the list, so the trail above the page would say it twice. */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /** "158 B", "1.2 KiB", "214 MiB", "20 GiB": binary units, three figures at most, or four, "1,023 KiB", just under the next. */
    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $step = 0;
        $value = (float) $bytes;

        while ($value >= 1024 && $step < count($units) - 1) {
            $value /= 1024;
            $step++;
        }

        return number_format($value, $value < 100 && round($value, 1) !== round($value) ? 1 : 0) . ' ' . $units[$step];
    }

    /** As the drawing writes times: "Today, 01:19", "Yesterday, 04:00", "Saturday, 18:20", "November 12", or "November 12, 21:44" for what is told to the minute however long ago. */
    public static function when(mixed $state, bool $minute = false): string
    {
        if (blank($state)) {
            return '';
        }

        $timezone = user()?->timezone ?? config('app.timezone', 'UTC');
        $at = Carbon::parse($state)->setTimezone($timezone);
        $now = Carbon::now($timezone);

        return match (true) {
            $at->isSameDay($now) => 'Today, ' . $at->format('H:i'),
            $at->isSameDay($now->copy()->subDay()) => 'Yesterday, ' . $at->format('H:i'),
            $at->greaterThan($now->copy()->subDays(6)->startOfDay()) && $at->lessThan($now) => $at->format('l, H:i'),
            default => $at->format(($at->year === $now->year ? 'F j' : 'F j, Y') . ($minute ? ', H:i' : '')),
        };
    }

    /* What they are made of ---------------------------------------------------------------------------------------- */

    /** "19.2 of 20 GiB in use.", as what is said of a full one has it, or '' when its machine hasn't said. */
    private function inUse(): string
    {
        $server = $this->server();
        $used = (int) ($server->retrieveResources()['disk_bytes'] ?? 0);

        return match (true) {
            $used === 0 => '',
            $server->disk > 0 => Storage::said($server) . ' in use.',
            default => self::bytes($used) . ' in use.',
        };
    }

    /**
     * How near its storage is to full (Storage::room), for whoever may delete some of what is in it, with how much is in use,
     * whether the server is down, as it is stopped once there is none left, and whether it can start as it is now; and how many
     * bytes there is room for, and how many it has in all, for whoever may put more in, if there is an end to it.
     *
     * @return array{room: string, said: string, free: ?int, whole: ?int, down: bool, starts: bool}
     */
    private function storage(): array
    {
        $server = $this->server();
        $told = $server->disk > 0 && $this->may(SubuserPermission::FileDelete) && !$server->isInConflictState();
        $down = $told && $server->retrieveStatus()->isStartable();

        return [
            'room' => $told ? Storage::room($server) : '',
            'said' => $told ? Storage::said($server) : '',
            'free' => $this->may(SubuserPermission::FileCreate) ? Storage::free($server) : null,
            'whole' => $this->may(SubuserPermission::FileCreate) && $server->disk > 0 ? $server->disk * 1024 ** 2 : null,
            'down' => $down,
            'starts' => $down && !Fix::stands($server),
        ];
    }

    /**
     * What of its files keeps the server from starting, for whoever may put it right here: one with a mistake in it, with
     * what is wrong on which line, or that they take all the storage it has (full).
     *
     * @return array{path: string, line: ?int, why: string}|array{full: string}|null
     */
    private function amiss(): ?array
    {
        $server = $this->server();
        if (Standing::of($server) || $server->isInConflictState() || !$server->retrieveStatus()->isStartable()) {
            return null;
        }
        $fix = Fix::of($server);

        return $fix?->at ?? ($fix?->of === 'full' && $fix->act !== null ? ['full' => (string) $fix->why] : null);
    }

    /**
     * What is wrong in the file the page opens on, for its first frame, as the script says it from then on: a mistake in it,
     * or, where none is found, what the server's log says of it.
     *
     * @param ?array<string, mixed> $amiss
     * @return ?array{line: ?int, says: string}
     */
    private function wrong(?array $amiss): ?array
    {
        $open = $this->first['open'] ?? null;
        if ($open === null) {
            return null;
        }
        $held = ($amiss['path'] ?? null) === implode('/', [...$open['dir'], $open['name']]);
        $found = Mistake::in($open['name'], $open['text'] ?? '') ?? ($held ? $amiss : null);
        if ($found === null) {
            return null;
        }
        // One that is no text any more, as when it was damaged, has no lines to show.
        $line = isset($open['text']) ? $found['line'] : null;

        return ['line' => $line, 'says' => ($line ? "Line $line $found[why]" : 'There is a mistake in it') . ', ' . ($held ? Mistake::STOPS : $open['comes']) . '.'];
    }

    /** @return array{entries?: array<int, array<string, mixed>>, trouble?: string, gone?: bool} */
    protected function listing(string $path): array
    {
        try {
            $files = $this->wings()->getDirectory(self::clean($path));
        } catch (RequestException $exception) {
            if (self::steps($path) !== [] && in_array($exception->response->status(), [400, 404], true)) {
                return ['gone' => true, 'trouble' => self::clean($path) . '/ is not there any more.'];
            }

            return $this->silent($exception);
        } catch (ConnectionException $exception) {
            return $this->silent($exception);
        }

        $entries = array_map(fn (array $file) => [
            'name' => $file['name'],
            'kind' => $kind = $this->kind($file),
            'size' => $kind === 'folder' ? '' : self::bytes((int) $file['size']),
            'modified' => self::when($file['modified']),
        ] + ($kind === 'archive' ? ['into' => self::unpacked($file['name'])] : []), array_filter($files, fn (array $file) => !self::isOurs($file['name'])));

        // Folders first, then files, each by name.
        usort($entries, fn (array $a, array $b) => [$a['kind'] !== 'folder', 0] <=> [$b['kind'] !== 'folder', 0] ?: strnatcasecmp($a['name'], $b['name']));

        return ['entries' => $entries];
    }

    /** What a press on a name does: "folder", "text", "big" (text the editor doesn't take), "archive", "sealed" (an archive that isn't unzipped here) or "other". */
    private function kind(array $file): string
    {
        $type = strtolower(trim(explode(';', $file['mime'])[0]));
        $jar = Str::endsWith(strtolower($file['name']), '.jar');

        return match (true) {
            $file['directory'] => 'folder',
            !$file['file'] || $file['symlink'] || $jar => 'other',
            in_array($type, File::ARCHIVE_MIMES, true) => in_array($type, self::$unzips ?? File::ARCHIVE_MIMES, true) ? 'archive' : 'sealed',
            in_array($type, ['application/octet-stream', 'application/java-archive', 'application/jar', 'application/pdf'], true),
            (bool) preg_match('#^(image/(?!svg)|audio/|video/|font/)#', $type) => 'other',
            $file['size'] > $this->editLimit() => 'big',
            default => 'text',
        };
    }

    /** What an archive unzips to, and whether that is one file rather than a folder. @return array{0: string, 1: bool} */
    private static function unpacked(string $name): array
    {
        $folder = preg_replace(self::ARCHIVES, '', $name);
        if ($folder !== $name && $folder !== '') {
            return [$folder, false];
        }
        $file = preg_replace(self::PACKED_ALONE, '', $name);

        return $file !== $name && $file !== '' ? [$file, true] : ["$name unzipped", false];
    }

    /** What is wrong with a name for something new in a folder, said as a fault under the field, or ''. */
    private function nameWrong(string $path, string $name, bool $folder): string
    {
        return match (true) {
            $name === '' => $folder ? 'Write a name for the folder.' : 'Write a name for the file, such as motd.txt.',
            str_contains($name, '/') => $folder
                ? "A folder's name has no / in it: make one folder, then the next in it."
                : "A file's name has no / in it: make the folder first, then the file in it.",
            $name === '.', $name === '..' => "$name already means a folder here: give it another name.",
            strlen($name) > 255 => 'A name is 255 characters at most.',
            (bool) preg_match('/[\x00-\x1f\x7f]/', $name) => 'A name is one line of text.',
            $this->has($path, $name) => "$name is here already: give this one another name.",
            default => '',
        };
    }

    /** Whether something is of the server's own software, which it is started by, or holds some of that. */
    private function starts(string $path): bool
    {
        $path = implode('/', self::steps($path));

        return array_filter(Game::startsBy($this->server()), fn (string $one) => str_starts_with("$one/", "$path/")) !== [];
    }

    /** Asked of Wings itself, as it writes a new file over one of the same name without a word. */
    private function has(string $path, string $name): bool
    {
        return in_array($name, array_column($this->wings()->getDirectory(self::clean($path)), 'name'), true);
    }

    /**
     * Does what was pressed, and says what that comes to for the server's next start, or why it wasn't done.
     *
     * @param Closure(): array<string, mixed> $do
     * @return array<string, mixed>
     */
    private function attempt(string $not, Closure $do): array
    {
        try {
            $answer = $do();

            return isset($answer['trouble']) || isset($answer['fault']) ? $answer : $answer + $this->changed();
        } catch (RequestException $exception) {
            if (self::full($exception)) {
                return ['trouble' => "$not: the server's storage hasn't the room. Delete something first, then try again."];
            }
            if ($exception->response->status() === 403) {
                return ['trouble' => "$not: QuackPlane keeps this file as the game needs it."];
            }
            report($exception);

            return ['trouble' => "$not: the server's machine turned it down. Open the folder again to see how it is now."];
        } catch (ConnectionException $exception) {
            report($exception);

            return ['trouble' => "$not: the server's machine didn't answer. Try again in a minute."];
        }
    }

    /**
     * What has come of a file that is about to be saved, or null where nothing has, or it is just what it is to be, as where
     * the answer to saving it was lost. Something that is writing to it is given a few seconds. Whoever may not read it is
     * told nothing of it.
     *
     * @return ?array<string, mixed>
     */
    private function before(string $path, string $text, string $mark): ?array
    {
        if ($mark === '' || !$this->may(SubuserPermission::FileReadContent)) {
            return null;
        }

        $looks = fn () => FileNews::since($this->server(), self::clean($path), $mark, $this->editLimit());
        for ($news = $looks(), $tries = 0; isset($news['busy']) && $tries < 3; $tries++) {
            Sleep::for(1)->second();
            $news = $looks();
        }
        if (isset($news['busy'])) {
            return $news;
        }
        if ($held = $news['held'] ?? null) {
            // Without the mark, the next is saved as it is.
            return ['mark' => '', 'trouble' => basename($path) . " isn't saved yet: on the server it is " . ($held === 'big' ? 'bigger than the editor opens' : 'no text any more') . '. Save once more puts yours in its place.'];
        }
        $new = array_intersect_key($news, ['gone' => 0, 'named' => 0, 'text' => 0]);

        return $new === [] || $new === ['text' => $text] ? null : $this->told($path, $news);
    }

    /**
     * That, as the page's script has it: times in words, each on the reader's own clock, the text in what a browser reads, and
     * where another file is in the folder by it, or one less, what is there now.
     *
     * @param array<string, mixed> $news
     * @return array<string, mixed>
     */
    private function told(string $path, array $news): array
    {
        $at = fn (array $what) => isset($what['at']) ? Power::when($what['at'], 'at ') : '';
        $path = $news['named']['path'] ?? $path;
        $dir = self::steps($path);
        $name = array_pop($dir);
        if (isset($news['named'])) {
            $news['named'] = ['at' => $at($news['named']), 'comes' => Mistake::comesOf($this->server(), self::clean($path))] + compact('name', 'dir') + array_diff_key($news['named'], ['path' => 0]);
        }
        if (isset($news['text'])) {
            $news = ['text' => convert_to_utf8($news['text']), 'size' => self::bytes($news['size']), 'modified' => self::when($news['modified'])] + $news;
        }
        if (isset($news['named']) || isset($news['gone']) || ($news['back'] ?? false)) {
            $news['entries'] = $this->listing(implode('/', $dir))['entries'] ?? null;
        }

        return array_intersect_key($news, ['gone' => 0, 'text' => 0]) ? ['at' => $at($news)] + $news : $news;
    }

    /** Wings says a full server in words, with the same code as other refusals. */
    private static function full(RequestException $exception): bool
    {
        return $exception->response->status() === 409 || str_contains((string) $exception->response->json('error'), 'disk space');
    }

    /**
     * Asked of Wings directly where Pelican's own call takes every refusal for a name that is taken.
     *
     * @param array<string, mixed> $asked
     */
    private function send(string $method, string $what, array $asked, int $seconds = 0): void
    {
        $this->wings()->getHttpClient()->timeout($seconds ?: (int) config('panel.guzzle.timeout'))
            ->{$method}("/api/servers/{$this->server()->uuid}/files/$what", $asked);
    }

    private function write(string $path, string $text): void
    {
        $file = self::clean($path);
        $this->wings()->getHttpClient()->withQueryParameters(['file' => $file])->withBody($text)
            ->post("/api/servers/{$this->server()->uuid}/files/write");
        Activity::event('server:file.write')->property('file', ltrim($file, '/'))->log();
    }

    /** Asks Wings for something that may take long. False when it is still at it, which it finishes by itself. */
    private function patiently(string $what, array $asked): bool
    {
        $began = microtime(true);

        try {
            $this->send('post', $what, $asked, self::WAIT);
        } catch (ConnectionException $exception) {
            if (microtime(true) - $began < self::WAIT - 1) {
                throw $exception;
            }

            return false;
        }

        return true;
    }

    /** @return array{trouble: string} */
    private function silent(?\Throwable $exception = null): array
    {
        if ($exception) {
            report($exception);
        }

        return ['trouble' => "The server's machine didn't answer, so its files can't be shown. Try again in a minute."];
    }

    protected function allow(SubuserPermission $permission): void
    {
        abort_unless($this->may($permission), 403);
    }

    private function may(SubuserPermission $permission): bool
    {
        return $this->given($permission) && !(in_array($permission, self::CHANGES, true) && (Standing::of($this->server()) || Held::of($this->server())));
    }

    /** Whether the reader is its owner, or was given this by them. */
    private function given(SubuserPermission $permission): bool
    {
        return (bool) user()?->can($permission, $this->server());
    }

    private function editLimit(): int
    {
        return min(self::EDIT, (int) config('panel.files.max_edit_size'));
    }

    private function now(): string
    {
        return Carbon::now(user()?->timezone ?? config('app.timezone', 'UTC'))->format('H:i');
    }

    /** A path's folders, from the top. @return string[] */
    protected static function steps(string $path): array
    {
        $steps = array_values(array_filter(explode('/', $path), fn (string $step) => $step !== '' && $step !== '.'));
        abort_if(in_array('..', $steps, true), 404);

        return $steps;
    }

    protected static function clean(string $path): string
    {
        return '/' . implode('/', self::steps($path));
    }

    /** The name of one thing in a folder, never a way out of it. */
    private static function one(string $name): string
    {
        abort_if($name === '' || $name === '.' || $name === '..' || str_contains($name, '/'), 422);

        return $name;
    }

    protected function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }

    private function wings(): DaemonFileRepository
    {
        return (new DaemonFileRepository())->setServer($this->server());
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return ListFiles::getResourcePageName();
    }
}
