<?php

namespace QuackHost\Livery\Pages;

use App\Enums\ResourceLimit;
use App\Enums\ServerState;
use App\Enums\StartupVariableType;
use App\Enums\SubuserPermission;
use App\Facades\Activity;
use App\Filament\Components\Forms\Fields\StartupVariable;
use App\Filament\Server\Pages\Settings;
use App\Models\Allocation;
use App\Models\Database;
use App\Models\EggVariable;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Services\Databases\DatabaseManagementService;
use App\Services\Users\UserUpdateService;
use Closure;
use Filament\Facades\Filament;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use QuackHost\Livery\Email;
use QuackHost\Livery\Held;
use QuackHost\Livery\LiveryTheme;
use QuackHost\Livery\Network;
use QuackHost\Livery\NewServer;
use QuackHost\Livery\Power;
use QuackHost\Livery\SetUpAgain;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * A server's Settings, as the drawing has them (drawings/plane, servers/[id]/settings.astro in design): what is set
 * once. Its name; the software it runs, with what that software is told as it starts or is set up, which Pelican keeps
 * on a Startup page; its ports and its databases, each a page of its own there; its size, and SFTP.
 *
 * Every part is shown to whoever may use it, so a member of staff who manages files finds SFTP here and nothing else,
 * and the page is there for whoever has a part. Each press is answered where it was pressed ($said), and what can't be
 * undone is asked in place. LiveryProvider puts this in Pelican's page's place.
 *
 * A plugin that knows a game's software has a part of its own in the place of Software (softwareFrom()), one that knows its
 * settings has one under that (gameFrom()), and what else its egg lets its owner set stands under both. One that backs up
 * databases says whether one about to be deleted can be brought back (databasesKeptBy()). The page stays open
 * while the software is set up, or its set-up failed (SetUpAgain), and all but the software works as ever; and while a
 * backup is restored, as after a change that failed, but for the databases, which the backup may have too.
 */
class ServerSettings extends Settings
{
    /** A name fits beside the state in the server's head. */
    public const NAME_LENGTH = 40;

    private const PASSWORD_LENGTH = 12;

    protected string $view = 'livery::settings';

    public string $name = '';

    /** @var array<int|string, string> each of the software's settings, by its variable's number */
    public array $values = [];

    public string $image = '';

    public string $startup = '';

    public string $port = '';

    public string $portFor = '';

    public string $databaseName = '';

    public string $password = '';

    /** @var array<string, array{0: string, 1: bool}> each part's answer to its last press: its words, and whether it is a refusal */
    #[Locked]
    public array $said = [];

    /** @var array<string, string> what is wrong in a field, by the field */
    #[Locked]
    public array $faults = [];

    /** What is asked before it is done: "again", "change", or a database's number to delete or give a new password. */
    #[Locked]
    public string $asking = '';

    #[Locked]
    public bool $settingPassword = false;

    /** The server's state in Pelican as the page was last looked at (follow()). */
    #[Locked]
    public string $state = '';

    /** @var ?array{host: string, name: string, user: string, password: string} a database's details, shown once */
    #[Locked]
    public ?array $made = null;

    /** @var list<array{0: Closure(Server): ?string, 1: ?Closure(Server): string[]}> */
    private static array $software = [];

    /** @var list<Closure(Server): ?array{part: string, has?: string[], out?: string[], image?: bool, seen?: string, rest?: string}> */
    private static array $game = [];

    /** @var ?Closure(Database): ?string */
    private static ?Closure $kept = null;

    /**
     * What stands in the place of Software for the servers a plugin knows the software of, by the name Livewire has it
     * under; the rest have their egg's own settings there, each in a field.
     *
     * @param Closure(Server): ?string $tell
     * @param ?Closure(Server): string[] $has which of the egg's variables it sets itself, each that only the installer reads
     *     among them: the others stand under it. Without it, it has them all.
     */
    public static function softwareFrom(Closure $tell, ?Closure $has = null): void
    {
        self::$software[] = [$tell, $has];
    }

    /**
     * How a server's game is played and who can join it, for the servers whose game a plugin knows the settings of, in a part
     * under Software: "part", by the name Livewire has it under; "has", which of the egg's variables are set there; "out",
     * which more are left out on purpose where a plugin has Software too, as nothing else would set its version; "image",
     * whether what it runs in is chosen there too; "seen", what its players know it by, where that is set there, as a
     * sentence begins with it; and "rest", what the egg's other settings are about, over those.
     *
     * @param Closure(Server): ?array{part: string, has?: string[], out?: string[], image?: bool, seen?: string, rest?: string} $tell
     */
    public static function gameFrom(Closure $tell): void
    {
        self::$game[] = $tell;
    }

    /**
     * What is said of a database's backups before it is deleted, by a plugin whose backups have them. Pelican's own have
     * the server's files alone.
     *
     * @param Closure(Database): ?string $tell
     */
    public static function databasesKeptBy(Closure $tell): void
    {
        self::$kept = $tell;
    }

    public static function databaseKept(Database $database): string
    {
        return (self::$kept ? (self::$kept)($database) : null) ?? "Backups of the server don't have it.";
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && (parent::canAccess() || self::staysFor($server)) && collect([
            SubuserPermission::SettingsRename, SubuserPermission::SettingsReinstall, SubuserPermission::StartupRead,
            SubuserPermission::AllocationRead, SubuserPermission::DatabaseRead, SubuserPermission::FileSftp,
        ])->contains(fn (SubuserPermission $permission) => user()?->can($permission, $server));
    }

    /** Whether the reader is shown Software there, which is where Settings says what is wrong with it (Fix, Recovery). */
    public static function showsSoftware(Server $server): bool
    {
        return collect([SubuserPermission::StartupRead, SubuserPermission::SettingsReinstall])->contains(fn (SubuserPermission $permission) => user()?->can($permission, $server));
    }

    /** Whether it is open though the server is held: by its set-up, or a backup being restored, and by nothing else. */
    private static function staysFor(Server $server): bool
    {
        return SetUpAgain::alone($server) || ($server->status === ServerState::RestoringBackup && !$server->transfer && !$server->node->isUnderMaintenance());
    }

    public function mount(): void
    {
        $server = $this->getRecord();
        if ($this->may(SubuserPermission::StartupRead)) {
            $server->ensureVariablesExist();
        }

        parent::mount();

        $this->name = $server->name;
        $this->state = (string) $server->status?->value;
        $this->image = $server->image;
        $this->startup = $server->startup;
        $this->values = $this->variables()->mapWithKeys(fn (ServerVariable $variable) => [$variable->variable_id => (string) $variable->variable_value])->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    protected function fillForm(): void {}

    /** What stands in Software's place began something, or it is over: what is set under it is out of use in between. */
    #[On('livery-look')]
    public function looked(): void
    {
        $this->state = (string) $this->getRecord()->status?->value;
    }

    /** Looked at every few seconds while the server is set up: its head, and the strip of its screens, change with it. */
    public function follow(): void
    {
        $state = (string) $this->getRecord()->status?->value;
        if ($state !== $this->state) {
            $this->state = $state;
            $this->dispatch('refresh-topbar');
            $this->dispatch('livery-look');
        }
    }

    public function rename(): void
    {
        $this->allow(SubuserPermission::SettingsRename);
        $server = $this->getRecord();
        $name = trim($this->name);
        $this->faults['name'] = match (true) {
            $name === '' => 'Write a name for the server.',
            mb_strlen($name) > self::NAME_LENGTH => 'A name is up to ' . self::NAME_LENGTH . ' characters: this one has ' . mb_strlen($name) . '.',
            default => '',
        };
        if ($this->faults['name'] !== '' || $name === $server->name) {
            return;
        }

        $old = $server->name;
        $server->forceFill(['name' => $name])->saveOrFail();
        Activity::event('server:settings.rename')->property(['old' => $old, 'new' => $name])->log();
        $this->name = $name;
        $this->say('name', 'Saved at ' . $this->now());
        $this->dispatch('refresh-topbar');
    }

    /**
     * What the software is told, saved. Something only its installer reads, such as the game's version, takes effect by
     * setting it up again, so that is asked first, and done with it; the rest once the server has restarted. On a new
     * server whose software couldn't be put on, whatever is told is tried at once: nothing in it is its owner's yet.
     *
     * Where a plugin's part has Software's place, this is what stands under it, which nothing is ever set up for.
     */
    public function saveSoftware(bool $sure = false): void
    {
        $server = $this->getRecord();
        [$part, $has] = self::part($server);
        $its = $part === null ? 'software' : 'game';
        if ($part !== null) {
            $this->allow(SubuserPermission::StartupRead);
            abort_if($has === null, 403);
            if (SetUpAgain::under($server) || $server->status === ServerState::RestoringBackup) {
                $this->say($its, (Held::of($server)?->says ?? 'The server is being ' . ($server->status === ServerState::RestoringBackup ? 'restored' : 'set up') . '.') . ' Save it once that is done.', true);

                return;
            }
        }
        $unset = $part === null && NewServer::stopped($server) && $this->may(SubuserPermission::SettingsReinstall);
        if ($part === null) {
            $this->allowSoftware($unset ? SubuserPermission::SettingsReinstall : SubuserPermission::StartupRead);
        }
        $this->said[$its] = ['', false];
        $this->faults = array_diff_key($this->faults, ['variables' => 1]);
        $sure = $sure && $this->asking === 'change';

        $changed = collect($this->may(SubuserPermission::StartupRead) ? $this->variables() : [])->filter(fn (ServerVariable $one) => $this->editable($one) && $this->typed($one) !== (string) $one->variable_value);
        $faults = [];
        foreach ($changed as $one) {
            if (($failed = self::failed($one, $this->typed($one))) !== []) {
                $faults[$one->variable_id] = $this->faultOf($one, $failed);
            }
        }
        $image = !self::play($server)['image'] && $this->image !== $server->image && in_array($this->image, $server->egg->docker_images, true) && $this->may(SubuserPermission::StartupDockerImage);
        $startup = $this->startup !== $server->startup && in_array($this->startup, $server->egg->startup_commands, true) && $this->may(SubuserPermission::StartupUpdate);
        $this->faults['variables'] = $faults;
        if ($faults || (!$unset && !$image && !$startup && $changed->isEmpty())) {
            $this->asking = '';

            return;
        }

        $again = $unset || ($part === null && $changed->contains(fn (ServerVariable $one) => self::installOnly($server, $one->variable->env_variable)));
        if ($again) {
            $this->allowSoftware(SubuserPermission::SettingsReinstall);
            if (!$sure && !$unset) {
                $this->asking = 'change';

                return;
            }
        }
        $this->asking = '';

        DB::transaction(function () use ($server, $changed, $image, $startup) {
            foreach ($changed as $one) {
                $old = (string) $one->variable_value;
                ServerVariable::query()->updateOrCreate(['server_id' => $server->id, 'variable_id' => $one->variable_id], ['variable_value' => $this->typed($one)]);
                Activity::event('server:startup.edit')->property(['variable' => $one->variable->env_variable, 'old' => $old, 'new' => $this->typed($one)])->log();
            }
            if ($image) {
                Activity::event('server:startup.image')->property(['old' => $server->image, 'new' => $this->image])->log();
                $server->forceFill(['image' => $this->image]);
            }
            if ($startup) {
                $names = array_flip($server->egg->startup_commands);
                Activity::event('server:startup.command')->property(['old' => $names[$server->startup] ?? 'Custom', 'new' => $names[$this->startup]])->log();
                $server->forceFill(['startup' => $this->startup]);
            }
            $server->saveOrFail();
        });
        $server->unsetRelation('serverVariables');

        if ($again) {
            $this->begin();

            return;
        }

        $this->say($its, 'Saved at ' . $this->now() . '. It takes effect once the server has restarted.');
    }

    public function askAgain(): void
    {
        $this->allowSoftware(SubuserPermission::SettingsReinstall);
        if (NewServer::stopped($this->getRecord())) {
            $this->saveSoftware();

            return;
        }
        $this->said['software'] = ['', false];
        $this->asking = 'again';
    }

    public function cancel(): void
    {
        $this->asking = '';
    }

    public function setUpAgain(): void
    {
        $this->allowSoftware(SubuserPermission::SettingsReinstall);
        if ($this->asking !== 'again') {
            return;
        }
        $this->asking = '';
        $this->begin();
    }

    private function begin(): void
    {
        if ($why = SetUpAgain::begin($this->getRecord(), user())) {
            $this->say('software', $why, true);

            return;
        }

        // The server's head waits for its backup, and so does the page. With none to wait for, it is being set up already.
        $this->dispatch('livery-set-up');
        $this->follow();
    }

    public function openPort(): void
    {
        $this->allow(SubuserPermission::AllocationCreate);
        $server = $this->getRecord();
        $this->said['ports'] = ['', false];
        abort_unless((bool) config('panel.client_features.allocations.enabled') && $server->allocation !== null, 403);
        if ($full = Network::full($server)) {
            $this->say('ports', $full, true);

            return;
        }
        if (($this->faults['port'] = Network::wrong($server, trim($this->port)) ?? '') !== '' || $this->throttled(ResourceLimit::AllocationCreate, 'ports')) {
            return;
        }

        $allocation = Network::open($server, (int) trim($this->port), mb_substr(trim($this->portFor), 0, 40));
        Activity::event('server:allocation.create')->subject($allocation)->property('allocation', $allocation->address)->log();
        $server->unsetRelation('allocations');
        $this->port = $this->portFor = '';
        $this->say('ports', "Opened {$allocation->address} at {$this->now()}. It takes traffic once the server has restarted.");
    }

    public function closePort(int $id): void
    {
        $this->allow(SubuserPermission::AllocationDelete);
        $server = $this->getRecord();
        $allocation = $server->allocations()->findOrFail($id);
        $this->faults['port'] = '';
        if (!$this->closable($allocation)) {
            return;
        }

        $address = $allocation->address;
        $server->releaseAllocations([$allocation->id], keepOne: true);
        Activity::event('server:allocation.delete')->subject($allocation)->property('allocation', $address)->log();
        $this->say('ports', "Closed $address at {$this->now()}.");
    }

    public function makeDatabase(DatabaseManagementService $service): void
    {
        $this->allow(SubuserPermission::DatabaseCreate);
        $server = $this->getRecord();
        $this->said['databases'] = ['', false];
        $this->made = null;
        if ($this->databasesHeld()) {
            return;
        }
        if ($server->databases()->count() >= $server->database_limit) {
            $this->say('databases', "{$server->database_limit} databases are the most this server has. Delete one to make another.", true);

            return;
        }

        $name = strtolower(trim($this->databaseName));
        $full = DatabaseManagementService::generateUniqueDatabaseName($name, $server->id);
        $rule = "A database's name is 3 to 24 letters, numbers and _";
        $odd = preg_match('/[^a-z0-9_]/', $name, $found) ? ($found[0] === ' ' ? 'a space' : "a “{$found[0]}”") : null;
        $this->faults['database'] = match (true) {
            $name === '' => 'Write a name for the database, such as coreprotect.',
            $odd !== null => "$rule: this one has $odd.",
            mb_strlen($name) < 3 || mb_strlen($name) > 24 => "$rule: this one has " . mb_strlen($name) . '.',
            $server->databases()->where('database', $full)->exists() => "There is already a database called $full: give this one another name.",
            default => '',
        };
        if ($this->faults['database'] !== '' || $this->throttled(ResourceLimit::DatabaseCreate, 'databases')) {
            return;
        }

        try {
            $host = $server->node->databaseHosts()->get()->first(fn ($host) => !$host->isFull());
            $database = $service->create($server, ['database' => $full, 'remote' => '%', 'database_host_id' => $host?->id ?? 0]);
        } catch (Throwable $exception) {
            report($exception);
            $this->say('databases', "The machine the databases are on didn't answer, so $full was not made. Try again in a minute.", true);

            return;
        }

        $this->databaseName = '';
        $this->details($database);
    }

    /** Before a database is deleted, or given a new password: each is asked, as neither can be taken back. */
    public function askDatabase(string $what, int $id): void
    {
        abort_unless(in_array($what, ['delete', 'password'], true), 422);
        $this->allow($what === 'delete' ? SubuserPermission::DatabaseDelete : SubuserPermission::DatabaseUpdate);
        $this->getRecord()->databases()->findOrFail($id);
        $this->said['databases'] = ['', false];
        $this->made = null;
        if ($this->databasesHeld()) {
            return;
        }
        $this->asking = "$what:$id";
    }

    /** A backup may have the server's databases, which are being filled from it then. */
    private function databasesHeld(): bool
    {
        if ($this->getRecord()->status !== ServerState::RestoringBackup) {
            return false;
        }
        $this->say('databases', 'The server is being restored, and its databases may be too. Try again once it is done.', true);

        return true;
    }

    public function deleteDatabase(DatabaseManagementService $service): void
    {
        $this->allow(SubuserPermission::DatabaseDelete);
        if ($database = $this->asked('delete')) {
            $this->onDatabase($database, fn () => $service->delete($database), 'was not deleted');
            if (!$this->said['databases'][1]) {
                $this->say('databases', "Deleted {$database->database} at {$this->now()}.");
            }
        }
    }

    public function newPassword(DatabaseManagementService $service): void
    {
        $this->allow(SubuserPermission::DatabaseUpdate);
        if (($database = $this->asked('password')) && $this->onDatabase($database, fn () => $service->rotatePassword($database), 'keeps the password it has')) {
            Activity::event('server:database.rotate-password')->subject($database)->property('name', $database->database)->log();
            $this->details($database->refresh());
        }
    }

    public function closeDetails(): void
    {
        $this->made = null;
    }

    public function askPassword(): void
    {
        $this->allow(SubuserPermission::FileSftp);
        $this->faults['password'] = '';
        $this->settingPassword = true;
    }

    public function keepPassword(): void
    {
        $this->password = '';
        $this->faults['password'] = '';
        $this->settingPassword = false;
    }

    /**
     * A password for SFTP alone, so an FTP program never holds the password to the account that pays for the server. It
     * is the one Pelican keeps for the person, which opens nothing else where everyone logs in at the account provider;
     * where the panel has its own log-in, it is changed on the account instead, and this is not offered. Whoever it is for is
     * told by email: somebody who got at their QuackPlane alone would have the files of every server of theirs by it.
     */
    public function setPassword(): void
    {
        $this->allow(SubuserPermission::FileSftp);
        abort_unless(self::ownPassword(), 403);
        $length = mb_strlen($this->password);
        $this->faults['password'] = match (true) {
            $length === 0 => 'Write the new SFTP password.',
            $length < self::PASSWORD_LENGTH => 'An SFTP password is at least ' . self::PASSWORD_LENGTH . " characters: this one has $length.",
            strlen($this->password) > 72 => 'An SFTP password is at most 72 characters.',
            default => '',
        };
        if ($this->faults['password'] !== '') {
            return;
        }

        // Pelican ends what is open with the one before it, as an SFTP program stays in with it otherwise.
        $user = app(UserUpdateService::class)->handle(Filament::auth()->user(), ['password' => $this->password]);
        DB::table('livery_sftp')->updateOrInsert(['user_id' => $user->id], ['at' => now()]);
        // This browser stays logged in: Laravel logs out a session that was made with another password than the account's,
        // which the session keeps a hash of.
        $guard = Filament::auth();
        session()->put('password_hash_' . Filament::getAuthGuard(), method_exists($guard, 'hashPasswordForCookie')
            ? $guard->hashPasswordForCookie($user->getAuthPassword())
            : $user->getAuthPassword());
        Activity::event('user:sftp-password')->subject($user)->log();
        Email::to($user, 'An SFTP password was set for your QuackHost account', [
            'An SFTP password was set on ' . Email::moment($user, now()) . '. It opens the files of every server you may manage files on, and nothing else. One you had before it no longer works.',
            "If it was not you, set another, which ends this one, and change your account's password: " . Settings::getUrl(panel: 'server', tenant: $this->getRecord()) . '#sftp',
        ]);
        $this->password = '';
        $this->settingPassword = false;
    }

    /** What is said of the reader's: when they set it, on whichever server that was. */
    public static function passwordSet(): string
    {
        $at = DB::table('livery_sftp')->where('user_id', user()?->id)->value('at');

        return $at === null ? 'Not set yet' : 'Set ' . Power::when(Carbon::parse($at), 'today at ');
    }

    /** Whether SFTP's password is one of its own: where nobody logs in to the panel with a password. */
    public static function ownPassword(): bool
    {
        return (bool) config('auth.disable_password_login', false);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->getRecord();
        $restoring = $server->status === ServerState::RestoringBackup;
        $under = $restoring || SetUpAgain::under($server);
        // What is under way is said over the answer to the last press, and what it came to until there is another.
        if ($restoring) {
            $said = ['The server is being restored.', false];
        } elseif (($under || ($this->said['software'][0] ?? '') === '') && ($line = SetUpAgain::line($server))) {
            $said = [$line['text'], $line['refused']];
        }
        [$part, $has] = self::part($server);
        $play = self::play($server);
        $images = $play['image'] ? [] : $server->egg->docker_images;
        $beside = Network::beside($server);

        return [
            'server' => $server,
            'may' => fn (SubuserPermission $permission) => $this->may($permission),
            'mine' => $server->owner_id === user()?->id || user()?->can('update', $server),
            'part' => $part,
            'under' => $has !== null,
            'play' => $play,
            'setUp' => $part === null ? $said ?? $this->said['software'] ?? ['', false] : $this->said['game'] ?? ['', false],
            'variables' => $this->may(SubuserPermission::StartupRead) ? $this->variables() : collect(),
            'images' => in_array($server->image, $images, true) ? $images : [],
            // "Java", where every image is a version of it; what else an egg runs on is its image.
            'imageName' => collect(array_keys($images))->every(fn ($name) => str_starts_with((string) $name, 'Java')) ? 'Java' : 'Image',
            'startups' => in_array($server->startup, $server->egg->startup_commands, true) ? $server->egg->startup_commands : [],
            'waiting' => $under,
            'unset' => $part === null && NewServer::stopped($server),
            'runs' => $server->retrieveStatus()->isStartingOrRunning(),
            'ports' => $this->may(SubuserPermission::AllocationRead) ? $server->allocations()->whereKeyNot($beside?->id)->orderByRaw('id = ? desc', [$server->allocation_id])->orderBy('port')->get() : collect(),
            'beside' => $beside,
            'databases' => $this->may(SubuserPermission::DatabaseRead) ? $server->databases()->with('host')->get() : collect(),
            'hasHosts' => $server->node->databaseHosts()->exists(),
            'mounts' => LiveryTheme::offersMounts($server) && user()?->can(SubuserPermission::MountRead, $server),
        ];
    }

    /** @return array{0: ?string, 1: ?string[]} the plugin's part that stands in Software's place, and the egg's variables it sets, where it leaves the others */
    private static function part(Server $server): array
    {
        foreach (self::$software as [$tell, $has]) {
            $part = $tell($server);
            if ($part !== null) {
                return [$part, $has ? $has($server) : null];
            }
        }

        return [null, null];
    }

    /** @return array{part: ?string, has: string[], out: string[], image: bool, seen: string, rest: string} a plugin's part with how its game is played (gameFrom()) */
    private static function play(Server $server): array
    {
        foreach (self::$game as $tell) {
            if ($play = $tell($server)) {
                break;
            }
        }

        return ($play ?? []) + ['part' => null, 'has' => [], 'out' => [], 'image' => false, 'seen' => '', 'rest' => 'Game settings'];
    }

    private static function partOf(Server $server): ?string
    {
        return self::part($server)[0];
    }

    /** Whether something else can be chosen for the server to run: in a plugin's part, or in what its egg lets its owner set. */
    public static function chooses(Server $server): bool
    {
        return self::partOf($server) !== null || count($server->egg->docker_images) > 1 || $server->egg->variables->contains(fn (EggVariable $one) => $one->user_viewable && $one->user_editable);
    }

    /**
     * The settings of its software its owner may see, in the egg's order: those of the egg it has now, as a server keeps
     * the ones of each egg it had, and none that a plugin's part has, in Software's place or under it.
     *
     * @return Collection<int, ServerVariable>
     */
    private function variables(): Collection
    {
        $server = $this->getRecord();
        [$part, $has] = self::part($server);
        $play = self::play($server);
        $has = [...$has ?? [], ...$play['has'], ...$part === null ? [] : $play['out']];

        return $server->serverVariables()->with('variable')->get()
            ->filter(fn (ServerVariable $one) => $one->variable?->user_viewable && $one->variable->egg_id === $server->egg_id && !in_array($one->variable->env_variable, $has, true))
            ->sortBy('variable.sort')
            ->values();
    }

    public function editable(ServerVariable $one): bool
    {
        return $one->variable->user_editable && $this->may(SubuserPermission::StartupUpdate);
    }

    private function typed(ServerVariable $one): string
    {
        $value = $this->values[$one->variable_id] ?? '';

        return is_bool($value) ? ($value ? '1' : '0') : trim((string) $value);
    }

    /** @return string[] which of the rules its egg gives a setting a value breaks, by Laravel's names for them */
    private static function failed(ServerVariable $one, string $value): array
    {
        $check = Validator::make(['value' => $value === '' ? null : $value], ['value' => $one->variable->rules]);

        return $check->fails() ? array_keys($check->failed()['value'] ?? ['' => []]) : [];
    }

    /**
     * What is wrong with a setting, from the rules its egg gives it, in the reader's words.
     *
     * @param string[] $failed the ones it broke (failed())
     */
    private function faultOf(ServerVariable $one, array $failed): string
    {
        // Of a pattern the letter that is in its way is said, where taking that out is enough.
        $odd = $failed === ['Regex'] ? collect(mb_str_split($this->typed($one)))->unique()->first(fn (string $letter) => self::failed($one, str_replace($letter, '', $this->typed($one))) === []) : null;
        $rules = $one->variable->rules;
        $name = $one->variable->name;
        $rule = fn (string $start) => collect($rules)->map(fn ($rule) => is_string($rule) && str_starts_with($rule, "$start:") ? substr($rule, strlen($start) + 1) : null)->filter(fn ($value) => $value !== null)->first();
        $number = array_intersect(['numeric', 'integer', 'int'], $rules) !== [];
        [$least, $most] = $rule('between') ? explode(',', $rule('between')) : [$rule('min'), $rule('max')];
        $size = match (true) {
            $least !== null && $most !== null => "$least to $most",
            $least !== null => "at least $least",
            $most !== null => "at most $most",
            default => null,
        };

        return match (true) {
            $this->typed($one) === '' => "Write the $name.",
            $number && !is_numeric($this->typed($one)) => "$name is a number" . ($size ? ", $size." : '.'),
            $odd !== null => "“{$this->typed($one)}” can't be the $name: leave out the " . ($odd === ' ' ? 'space' : "“{$odd}”") . '.',
            $size !== null && array_intersect(['Between', 'Min', 'Max'], $failed) !== [] => $number ? "$name is $size." : "$name is $size characters: this one has " . mb_strlen($this->typed($one)) . '.',
            $rule('in') !== null => "$name is one of " . str_replace(',', ', ', $rule('in')) . '.',
            default => "“{$this->typed($one)}” is not a $name the software takes.",
        };
    }

    /**
     * Whether a variable is the installer's alone: its script names it, and nothing that runs as the server starts does,
     * neither the startup command nor the files Wings writes the egg's settings into (Bedrock's server.properties). One
     * that none of them names is read by the game or its image as it starts (Hytale's), so a restart is enough. An egg
     * with AUTO_UPDATE runs on an image that installs the game again at every start, from the installer's own variables.
     */
    public static function installOnly(Server $server, string $env): bool
    {
        $egg = $server->egg;
        $named = fn (?string $text) => (bool) preg_match('/\b' . preg_quote($env, '/') . '\b/', (string) $text);

        return $named($egg->copy_script_install)
            && !$named($server->startup)
            && !$named($egg->inherit_config_files)
            && !$egg->variables->contains('env_variable', 'AUTO_UPDATE');
    }

    /** @return array{type: StartupVariableType, options: string[]} how a setting is filled in */
    public function fieldOf(ServerVariable $one): array
    {
        $in = collect($one->variable->rules)->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'in:'));

        return ['type' => StartupVariable::typeForRules($one->variable->rules), 'options' => $in ? array_map('trim', explode(',', substr($in, 3))) : []];
    }

    /** A port can be closed but for the one players join by, with the one beside it, and one an admin has locked. */
    public function closable(Allocation $allocation): bool
    {
        $server = $this->getRecord();

        return !in_array($allocation->id, [$server->allocation_id, Network::beside($server)?->id], true) && $this->may(SubuserPermission::AllocationDelete)
            && (!$allocation->is_locked || user()?->can('update', $server->node));
    }

    private function details(Database $database): void
    {
        $this->made = [
            'host' => $database->address(),
            'name' => $database->database,
            'user' => $database->username,
            'password' => $this->may(SubuserPermission::DatabaseViewPassword) ? $database->password : '',
        ];
    }

    /** The database the page asked about, and the question answered. */
    private function asked(string $what): ?Database
    {
        [$was, $id] = [...explode(':', $this->asking, 2), ''];
        $this->asking = '';

        return $was === $what && !$this->databasesHeld() ? $this->getRecord()->databases()->find((int) $id) : null;
    }

    private function onDatabase(Database $database, callable $do, string $otherwise): bool
    {
        $this->said['databases'] = ['', false];
        try {
            $do();

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $this->say('databases', "The machine the databases are on didn't answer, so {$database->database} $otherwise. Try again in a minute.", true);

            return false;
        }
    }

    private function throttled(ResourceLimit $limit, string $part): bool
    {
        try {
            $limit->hit($this->getRecord());

            return false;
        } catch (TooManyRequestsHttpException $exception) {
            $this->say($part, 'That is many in a short while. Try again in ' . ($exception->getHeaders()['Retry-After'] ?? 60) . ' seconds.', true);

            return true;
        }
    }

    private function may(SubuserPermission $permission): bool
    {
        return (bool) user()?->can($permission, $this->getRecord());
    }

    /** Each press is asked again on the server: the page shows no button its reader may not use, but a request may name one. */
    private function allow(SubuserPermission $permission): void
    {
        $server = $this->getRecord();
        abort_unless($this->may($permission) && (!$server->isInConflictState() || self::staysFor($server)), 403);
    }

    /** What the software is told, and setting it up again: not while it is being set up, nor where a plugin has the say. */
    private function allowSoftware(SubuserPermission $permission): void
    {
        $this->allow($permission);
        $server = $this->getRecord();
        abort_if(SetUpAgain::under($server) || $server->status === ServerState::RestoringBackup || self::partOf($server) !== null, 403);
    }

    private function say(string $part, string $words, bool $wrong = false): void
    {
        $this->said[$part] = [$words, $wrong];
    }

    private function now(): string
    {
        return now(user()->timezone ?? 'UTC')->format('H:i');
    }
}
