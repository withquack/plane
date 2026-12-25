<?php

namespace QuackHost\Livery\Livewire;

use App\Enums\ContainerStatus;
use App\Enums\ServerState;
use App\Enums\SubuserPermission;
use App\Facades\Activity;
use App\Filament\Server\Pages\Settings;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use QuackHost\Livery\Bill;
use QuackHost\Livery\Eula;
use QuackHost\Livery\Fix;
use QuackHost\Livery\FollowRestart;
use QuackHost\Livery\Game;
use QuackHost\Livery\Held;
use QuackHost\Livery\Login;
use QuackHost\Livery\Newer;
use QuackHost\Livery\NewServer;
use QuackHost\Livery\Notes;
use QuackHost\Livery\Pages\ServerFiles;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\People;
use QuackHost\Livery\Players;
use QuackHost\Livery\Power;
use QuackHost\Livery\Recovery;
use QuackHost\Livery\SetUpAgain;
use QuackHost\Livery\Standing;
use QuackHost\Livery\Storage;
use QuackHost\Livery\Ticks;
use QuackHost\Livery\Whose;
use QuackHost\Livery\Withheld;

/**
 * The head of a server's screens, as the drawing's (drawings/plane, components/server-head.astro in design): what it
 * is, how it is and the buttons that start and stop it. They belong to the server, not to one screen, so they stand at
 * the same place on every one of them.
 *
 * The button to press is the one in orange: a stopped server's is Start, and a running one has none, as neither Restart
 * nor Stop is the thing to do. Where something is known to be in the way of its start, what puts that right is, and Start
 * is outlined until it is (Fix): each screen but the console, and the one it is put right on, has the way to it. While it
 * stops, Stop becomes Force stop, which asks first, in a band under the head, as it stands where Stop stood and ends the
 * server without saving: what goes, by the game's own saves, and what stays, then why a stop takes time, as waiting costs
 * nothing, and, in a restart, that the server starts again after. Where the stop ends meanwhile, the band says that in the
 * question's place until it is closed. Staff who may not start and stop it see no buttons.
 *
 * What is wrong with one that runs all the same is said there too, as nothing else on those screens would tell: that its
 * storage is almost full, with the way to Files (Storage), and that it can't keep up, with the way to its console (Ticks);
 * and so is why it had crashed, where its machine started it again after that (Recovery), and, for as long as its owner has
 * it stay on a version of its game, which newer one can't join, with the way to Settings (Newer).
 *
 * It is as tall in every state a server comes to by itself: under its name is what it is, its game, its address and, to
 * others, whose it is, and how it is, in one line whatever there is to say. That is since when, how many are on while it runs,
 * in a place kept for it, and one thing more, the first of those that are so: that the page stands still, what keeps the server
 * down, what this tab sends to it, what holds it back, and what can wait. What a screen says of these over its own list is said
 * here first where it came by itself, as nothing moves for it then, and a press shows it there (resources/js/comes.js). A new
 * server's line says that it was never started, and on every screen but the console, whose foot has it, what its first Start
 * accepts (Eula).
 *
 * A start that waits for a login to its game's maker (Login) says so there, and leads to the console, where it is given:
 * whoever pressed Start on Files would otherwise see a start that never ends. Stop ends it at once, as nothing is open yet.
 * Where the account may not own the game, the console offers another in orange, so Start, which tries the same one again,
 * is outlined.
 *
 * A press goes to Wings from here, on whichever screen it was made, and the state beside the name follows it: asked for
 * every two seconds while the server starts or stops, or told by the console's own connection where that is open. While
 * nothing goes on it is asked for as often as the list of servers does, on every screen but the console, so one that
 * crashed or that someone else stopped is seen there too; and where nothing answers, the line under the name says since
 * when (resources/js/still.js).
 *
 * It also sees a server taken up by something longer: set up again (SetUpAgain) or restored. Pelican then refuses every
 * screen but the console, so whoever is on another is brought there, and so is the address of one (Standing). Settings
 * stays open while a server is set up or restored, and a plugin whose own screen stays open in some of that says so ($open). One
 * whose software couldn't be put on leads there, to whoever may set it up again, and a new one's console does it at once. What
 * a plugin holds it for longer has words, screens and a way there of its own (Held).
 *
 * What its bill sets for it is said there too, on every screen, to its owner: by when an unpaid renewal is to be paid, or how
 * to keep a server that ends on a day that is set, which stands beside its state (Bill). A suspended server's line says why it
 * is, if the reader is told, and its owner has the one thing that brings it back in place of the buttons, in orange, or none
 * once that is done; its staff have the buttons, out of use. One that has ended has no address and nothing to start: its owner
 * has the one way back in their place (Standing). It looks now and then whether that is still so, as an invoice is paid in
 * another window, and the page is loaded anew once it isn't.
 */
class ServerHead extends Component
{
    /** How long a press is waited for before its state is believed again, in seconds: Wings acts on it a moment later. */
    private const WAIT = 6;

    /** @var array<string, ServerState|ServerState[]|Closure(Server): bool> the screens that stay open in a state that closes the rest, or while they say so themselves, by the word in their address */
    public static array $open = ['settings' => [...SetUpAgain::STATES, ServerState::RestoringBackup]];

    /** @var list<Closure(Server): ?array{0: string, 1: string, 2: string[]}> what plugins have for its owner to do at some time or other, for a server that nothing holds: words, where they lead, and the screens that say so themselves */
    public static array $leaves = [];

    #[Locked]
    public Server $server;

    /** The name of the route this stands on, as its own requests have another. */
    #[Locked]
    public string $route = '';

    /** Force stop was pressed once, and waits to be answered. */
    #[Locked]
    public bool $forcing = false;

    /** The stop that is asked to be forced is a restart's, so the server starts again after it (FollowRestart). */
    #[Locked]
    public bool $restarts = false;

    /** How the stop ended that it was asked to force, in words, where it did so before the answer: said until it is closed. */
    #[Locked]
    public string $went = '';

    /** Why the last press could not be done, in words. */
    #[Locked]
    public string $fault = '';

    /** The state a press leads to, shown until Wings has it or it is past its time. */
    #[Locked]
    public ?string $expects = null;

    #[Locked]
    public int $until = 0;

    /** Until when Wings isn't believed at all: after a restart's stop was forced it says starting, then offline. */
    #[Locked]
    public int $deaf = 0;

    #[Locked]
    public bool $onConsole = false;

    /** How it stood as the page was drawn (Standing::word). */
    #[Locked]
    public string $standing = '';

    /** Start accepts Minecraft's EULA, as the page says where it is pressed (Eula). */
    #[Locked]
    public bool $accepts = false;

    /** "3 of 20 on", while it runs, as that is who a press on Stop or Restart sends off; where the game says. */
    #[Locked]
    public string $playing = '';

    /** Its game was asked how many are on: without an answer, no place is kept for it any more. */
    #[Locked]
    public bool $counted = false;

    /** Set up again was pressed, and isn't done. */
    #[Locked]
    public bool $awaiting = false;

    /** Whether something held it when last drawn, as being set up or restored does, so nothing else could be done with it. */
    #[Locked]
    public ?bool $held = null;

    /** When it was last drawn, so the screen is told what was done to the server since. */
    #[Locked]
    public int $looked = 0;

    /** From when the console saw that, until its log was told what was done to the server meanwhile. */
    #[Locked]
    public ?int $heldFrom = null;

    /** When what the log was last told of was done to it. */
    #[Locked]
    public ?int $did = null;

    /** It was starting or stopping when last drawn, so the screen under it is told how that ended (render). */
    #[Locked]
    public bool $settling = false;

    /** That ended with the server down. Whether it crashed is told to the panel a moment later, so the screen is told once more (look). */
    #[Locked]
    public bool $fell = false;

    /** Whether it was up when last drawn while nothing went on, so the screen is told as well where that changed in between. */
    #[Locked]
    public ?bool $ran = null;

    /** How near its storage was to full when last drawn (Storage::room), as that fills up while it runs: the screen is told where it changed in between. */
    #[Locked]
    public ?string $fills = null;

    /** Whether its machine was out of reach when last drawn, so the console's own part is told, as no commands go in then. */
    #[Locked]
    public ?bool $away = null;

    /** What the menu says beside its screens (Notes), as a mark of it when last drawn, or null where the menu is being drawn anew as well. */
    #[Locked]
    public ?string $noted = null;

    public function mount(): void
    {
        $this->onConsole = request()->routeIs('filament.server.pages.console');
        $this->route = (string) request()->route()?->getName();
        $this->awaiting = SetUpAgain::asked($this->server) !== null;
        $this->standing = Standing::word($this->server);
    }

    /** Settings began it, or what stands at the foot of the log, so it is watched from now. */
    #[On('livery-set-up')]
    public function begun(): void
    {
        $this->awaiting = true;
    }

    /** The console's connection says each change as it happens; without a state, that something else of the server has changed. */
    #[On('console-status')]
    public function told(?string $state = null): void
    {
        $status = $state ? ContainerStatus::tryFrom($state) : null;
        if (!$status) {
            $this->server->refresh();

            return;
        }

        cache()->put("servers.{$this->server->uuid}.status", $status, now()->addSeconds(15));
        cache()->forget("servers.{$this->server->uuid}.resources");

        if ($this->expects !== null && time() < $this->deaf) {
            return;
        }

        // On its way up it may still be said to be down, until Wings has acted on the press; and one that is ended there and
        // then to be stopping, for the second or two that takes.
        $before = match ($this->expects) {
            ContainerStatus::Starting->value => $status->isOffline(),
            ContainerStatus::Offline->value => $status === ContainerStatus::Stopping,
            default => false,
        };
        if ($before && time() <= $this->until) {
            return;
        }

        $this->expects = null;
        $this->server->refresh();
    }

    /** How many are on: asked once the page is there, and by the console as it sees someone come or go. */
    #[On('livery-players')]
    public function count(): void
    {
        $runs = !$this->server->isInConflictState() && $this->server->retrieveStatus() === ContainerStatus::Running;
        $players = $runs ? Players::of($this->server) : null;
        $this->playing = isset($players['playing'], $players['places']) ? "{$players['playing']} of {$players['places']} on" : '';
        $this->counted = true;
    }

    /** Settings renamed it. */
    #[On('refresh-topbar')]
    public function renamed(): void
    {
        $this->server->refresh();
        $this->noted = null;
    }

    /** Asked again while something goes on, or as the console's connection is refused: the state as Wings has it now. */
    #[On('livery-look')]
    public function look(): void
    {
        $this->server->forgetStatus();
        $this->glance();
    }

    /** Asked again while nothing goes on: the state is then some seconds old at most, as in the list of servers. */
    public function glance(): void
    {
        $this->server->refresh();
        if ($this->fell) {
            $this->fell = false;
            $this->dispatch('livery-settled', running: false);
        }

        if (!self::keeps($this->server, $this->screen())) {
            $this->redirect(Standing::home($this->server), navigate: true);
        } elseif (Standing::word($this->server) !== $this->standing) {
            // Every part of the page is another now. The browser has the address: Files writes it as folders are opened.
            $this->js('window.Livery.again()');
        } else {
            $this->awaiting = SetUpAgain::asked($this->server) !== null;
        }
    }

    /** What is in the way of a start was found, or put right, so another button may be the one to press. */
    #[On('livery-mends')]
    public function weigh(): void
    {
        $this->noted = null;
    }

    /** A file was changed (Files), which its start may depend on, or make room for. */
    #[On('livery-changed')]
    public function changed(): void
    {
        cache()->forget("servers.{$this->server->uuid}.resources");
        Fix::look($this->server, again: true);
    }

    /**
     * What there is to do about its bill: what its owner can, and as QuackHost closes, where whoever has its backups takes one
     * along, which Backups says itself.
     *
     * @return ?array{0: string, 1: ?string} words, and where they lead
     */
    private function owes(Bill $bill): ?array
    {
        if ($bill->does !== null || !$bill->last?->closing() || $this->screen() === 'backups') {
            return $bill->does;
        }
        $backups = Standing::way(ListBackups::class);

        return $backups === null ? ['It ends as QuackHost closes', null] : ['QuackHost closes: download a backup', $backups];
    }

    /**
     * What is in the way of its start, for a screen that doesn't say that itself, nor is the console: words, and where they lead.
     *
     * @return string[]
     */
    private function lead(): array
    {
        if ($this->onConsole) {
            return [];
        }
        if ($held = Held::of($this->server)) {
            return in_array($this->screen(), $held->on, true) ? [] : $held->lead ?? [];
        }
        if (in_array($this->server->status, SetUpAgain::FAILED, true)) {
            return $this->screen() !== 'settings' && SetUpAgain::alone($this->server) && Whose::changes(user(), $this->server)
                ? ['Set it up again', Settings::getUrl(tenant: $this->server) . '#software'] : [];
        }
        $fix = Fix::of($this->server);

        return $fix === null || $this->tells($fix->on) ? [] : $fix->lead;
    }

    /**
     * What is left to do at some time or other, where no screen's way there is on it already.
     *
     * @return ?array{0: string, 1: string} words, and where they lead
     */
    private function leaves(): ?array
    {
        $all = collect(self::$leaves)->map(fn (Closure $leaves) => $leaves($this->server))->filter();
        $left = $all->first(fn (array $one) => !in_array($this->screen(), $one[2], true));

        return $left === null ? null : [$left[0], $left[1]];
    }

    /** And what would keep one that runs from starting again: words, and where they lead, if anywhere. @return array<int, ?string> */
    private function ahead(): array
    {
        $fix = Fix::ahead($this->server);

        return $fix === null || $this->tells($fix->on) ? [] : $fix->lead;
    }

    /** Whether this screen leads to the console for why the server had crashed, before it was started again. */
    private function recalls(ContainerStatus $status): bool
    {
        $had = $this->onConsole ? null : Recovery::of($this->server, $status);

        return $had?->cause !== null && !$this->tells($had->on);
    }

    /**
     * Whether this screen is one of these, which say it themselves: Settings does over Software, which not all of the staff are
     * shown.
     *
     * @param string[] $screens
     */
    private function tells(array $screens): bool
    {
        $screen = $this->screen();

        return in_array($screen, $screens, true) && ($screen !== 'settings' || ServerSettings::showsSoftware($this->server));
    }

    /** Which screen this is, by its route: "files", "mods". */
    private function screen(): string
    {
        return explode('.', $this->route)[3] ?? '';
    }

    /** Whether a screen stays open as the server is now, by the word in its address: its console always does, while its machine is there. */
    public static function keeps(Server $server, string $screen): bool
    {
        if (!$server->isInConflictState()) {
            return true;
        }
        if (Standing::of($server) && !Standing::keeps($server, 'console')) {
            return Standing::keeps($server, $screen);
        }
        $open = self::$open[$screen] ?? [];

        return $screen === 'console' || Standing::keeps($server, $screen) || Held::keeps($server, $screen)
            || ($open instanceof Closure ? $open($server) : in_array($server->status, Arr::wrap($open), true));
    }

    /** By its button, or by what put right what was in its way (Mending). */
    #[On('livery-start')]
    public function start(): void
    {
        $this->power('start', SubuserPermission::ControlStart, ContainerStatus::Starting);
    }

    /** By its button, or by what turned off what held the server back (KeepsUp). */
    #[On('livery-restart')]
    public function restart(): void
    {
        $this->power('restart', SubuserPermission::ControlRestart, ContainerStatus::Stopping);
    }

    public function stop(): void
    {
        $waits = Login::of($this->server) !== null;
        $this->power('stop', SubuserPermission::ControlStop, $waits ? ContainerStatus::Offline : ContainerStatus::Stopping, $waits);
    }

    /** "Set up again", at the foot of the log of a new server whose software couldn't be put on. */
    #[On('livery-again')]
    public function again(): void
    {
        abort_unless(user()?->can(SubuserPermission::SettingsReinstall, $this->server), 403);
        $this->fault = '';
        $this->server->refresh();

        // Someone else may have pressed it since it was drawn.
        if (NewServer::stopped($this->server) && SetUpAgain::alone($this->server)) {
            $runs = NewServer::runs($this->server);
            $this->fault = (string) SetUpAgain::begin($this->server, user());
            if ($this->fault === '') {
                $this->awaiting = true;
                $this->dispatch('livery-says', words: People::name(user()) . " began setting up $runs");
            }
        }
        // The foot of the log is another now.
        $this->dispatch('console-status');
    }

    /** "Log in with another account", at the foot of the log of a server whose login's account may not own the game. */
    #[On('livery-other-login')]
    public function another(): void
    {
        abort_unless(user()?->can(SubuserPermission::ControlStart, $this->server), 403);
        $this->server->refresh();
        $this->server->forgetStatus();

        // Someone else may have started it again since it was drawn.
        if (!Login::refused($this->server)) {
            return;
        }

        try {
            Login::forget($this->server);
        } catch (ConnectionException|RequestException $exception) {
            $this->unanswered($exception);

            return;
        }

        $this->dispatch('livery-says', words: People::name(user()) . ' had the server forget its ' . Game::name($this->server) . ' login');
        $this->start();
    }

    public function askForce(): void
    {
        $this->forcing = true;
        $this->went = '';
        $this->restarts = Power::restarts($this->server);
    }

    public function keepWaiting(): void
    {
        $this->forcing = false;
    }

    /** What came of the stop is read: the focus goes to what can be pressed now. */
    public function close(): void
    {
        $this->went = '';
        $this->dispatch('livery-goes-on', next: '.lv-head-power > button:not([aria-disabled="true"])', title: '');
    }

    public function forceStop(): void
    {
        abort_unless($this->forcing, 409);

        // The stop may have ended by itself since the page last asked: then there is nothing left to force, which is said in the
        // question's place (render), and a kill would hit the server a restart is starting.
        $this->server->forgetStatus();
        if (!in_array($this->server->retrieveStatus(), [ContainerStatus::Stopping, ContainerStatus::Missing], true)) {
            return;
        }

        // Read before the forced stop is itself the last thing done.
        $restarts = Power::restarts($this->server);
        $this->power('kill', SubuserPermission::ControlStop, $restarts ? ContainerStatus::Starting : ContainerStatus::Offline);

        if ($restarts && $this->expects !== null) {
            $this->deaf = time() + FollowRestart::AFTER;
            $this->until = $this->deaf + self::WAIT;
            FollowRestart::dispatch($this->server)->delay(FollowRestart::AFTER);
        }
    }

    /** @param bool $waits whether it is a start that waits for a login, which doesn't hear a stop: it is ended there and then */
    private function power(string $signal, SubuserPermission $permission, ContainerStatus $leadsTo, bool $waits = false): void
    {
        abort_unless(user()?->can($permission, $this->server), 403);

        $this->fault = $this->went = '';
        $this->forcing = false;
        $this->server->refresh();

        if ($this->server->isInConflictState()) {
            return;
        }

        $stays = $signal === 'stop' && $this->server->retrieveStatus()->isStartable();
        try {
            $accepted = $signal === 'start' && $this->accepts && Eula::accept($this->server);
            if ($waits) {
                Login::end($this->server);
                Activity::event("server:power.$signal")->subject($this->server)->log();
            } else {
                app(DaemonServerRepository::class)->setServer($this->server)->power($signal);
            }
        } catch (Withheld $withheld) {
            $this->withheld($signal, $withheld->getMessage());

            return;
        } catch (ConnectionException|RequestException $exception) {
            $this->unanswered($exception);

            return;
        }

        $this->server->forgetStatus();
        $this->server->refresh();
        // What goes in with this start is put in place first: the server is Setting up from here on.
        if ($this->server->isInConflictState()) {
            $this->dispatch('livery-power');

            return;
        }
        $this->expects = $leadsTo->value;
        $this->until = time() + self::WAIT;
        $this->dispatch('livery-power');
        // One that is down already is in no other state for it, so nothing else tells the foot of its log that it isn't started again.
        if ($stays && $this->onConsole) {
            $this->dispatch('console-status');
        }
        if ($accepted) {
            $this->dispatch('livery-says', words: People::name(user()) . ' accepted the Minecraft EULA by starting the server: eula.txt says eula=true');
        }
    }

    /** A start or a restart that isn't made, as it would cost too much: that is why, where it was pressed. */
    private function withheld(string $signal, string $why): void
    {
        if ($this->onConsole) {
            $this->dispatch('livery-says', words: "The server isn't {$signal}ed: " . rtrim($why, '.'));
        } else {
            $this->fault = $why;
        }
        // What led to the press goes on, if the server does.
        $this->dispatch('console-status');
    }

    private function unanswered(ConnectionException|RequestException $exception): void
    {
        report($exception);
        $this->fault = "The machine {$this->server->name} runs on didn't answer, so nothing changed. Try again in a minute.";
        // What led to the press goes on, if the server does.
        $this->dispatch('console-status');
    }

    /** How the stop ended while it was asked whether to force it: by itself, or as somebody else did force it. */
    private function ended(): string
    {
        if (Power::last($this->server)?->event === 'server:power.kill') {
            return 'The server was stopped without saving meanwhile.';
        }

        return 'The server stopped by itself' . (Game::known($this->server) ? ', with its world saved.' : '.') . ($this->restarts ? ' Its restart went on from there.' : '');
    }

    /** A start its machine didn't begin, as it doesn't while the server's files take more than its storage: that is why, where Start was pressed. */
    private function refused(): void
    {
        cache()->forget("servers.{$this->server->uuid}.resources");
        $full = Storage::full($this->server);
        if ($full === null) {
            return;
        }
        if ($this->onConsole) {
            $this->dispatch('livery-says', words: "The server can't start, as its storage is full: $full");
        } else {
            $this->fault = "Its storage is full, $full, so it can't start.";
        }
    }

    /**
     * As something takes the server or lets go of it, the menu is told, as most of its screens are closed then, and a screen that
     * stays open meanwhile. That one is told too where all of it was between two looks: one that was down before goes neither up
     * nor down as another of its people has it restored. On the console, what is at the foot of the log changes too, and what was
     * done to it then stands in the log: the head says so only until the server has started.
     */
    private function holds(bool $up): void
    {
        [$was, $this->held] = [$this->held, $this->server->isInConflictState()];
        [$looked, $this->looked] = [$this->looked, time()];
        $other = $was !== null && $was !== $this->held;
        if (!$this->onConsole) {
            if ($other) {
                $this->dispatch('refresh-topbar')->to(Navbar::class);
            }
            if (($other || ($was === false && Power::did($this->server, $looked) !== null)) && self::keeps($this->server, $this->screen())) {
                $this->dispatch('livery-settled', running: $up);
            }

            return;
        }
        if ($other) {
            $this->dispatch('console-status');
            $this->dispatch('refresh-topbar');
            $this->noted = null;
        }
        if ($this->held) {
            $this->heldFrom ??= time();

            return;
        }
        $since = $this->heldFrom ?? ($was === false ? $looked : null);
        $did = $since === null ? null : Power::did($this->server, $since);
        // Known a moment after it was let go of, where this is drawn in between. And what is done after a crash by itself may be over
        // before this looks again.
        if ($did !== null && ($this->heldFrom !== null || ($did['fell'] !== null && $did['at'] !== $this->did))) {
            [$this->heldFrom, $this->did] = [null, $did['at']];
            $this->dispatch('livery-says', words: $did['says'], over: true, fell: $did['fell']);
        }
    }

    /** The menu asks for nothing by itself, so it is drawn anew once what it says beside a screen has come, or is over. */
    private function notes(): void
    {
        [$noted, $this->noted] = [$this->noted, hash('xxh32', serialize(Notes::of($this->server)))];
        if ($noted !== null && $noted !== $this->noted) {
            $this->dispatch('refresh-topbar')->to(Navbar::class);
        }
    }

    /**
     * What the screen under it says over its list, or at a form's foot, in a few words, for as long as it has come by itself and
     * isn't shown there, by where the line has it: what keeps the server down (first), what holds it back (then), and what can
     * wait (last).
     *
     * @return array<string, array<string, string>> the words, by what they are about
     */
    private function late(ContainerStatus $status, bool $crashed): array
    {
        $down = $status->isStartable();
        // The screen may know a moment before this does that there is little left.
        $full = Storage::room($this->server) === 'none';
        $room = ['room' => 'Storage is ' . ($full ? '' : 'almost ') . 'full: make room'];

        return [
            'first' => ['cause' => $crashed ? 'See why' : ($down ? "Can't start: see why" : "Can't restart: see why")] + ($full ? $room : []),
            'then' => $full ? [] : $room,
            'last' => ['left' => 'Not every plugin can load: see why', 'waits' => 'A change waits for ' . ($down ? 'the next start' : 'a restart') . ': see which'],
        ];
    }

    /**
     * What is said in the place of such a line once it has ended by itself: what became of what it said. Of two, the first is for
     * where the server has come up since the line was there, by when that was (up).
     *
     * @return array<string, int|string|string[]> by what it was about
     */
    private function past(ContainerStatus $status, ?string $since): array
    {
        $runs = $status === ContainerStatus::Running;
        $ran = $runs ? (int) ($this->server->retrieveResources()['uptime'] ?? 0) : 0;
        $up = $ran > 0 ? Str::before(Str::after((string) $since, 'Up '), ',') : '';
        $starts = $status === ContainerStatus::Starting;

        return [
            'up' => $ran > 0 ? now()->subMillis($ran)->getTimestamp() : 0,
            'cause' => $starts ? 'The server is starting. The console shows how it goes.'
                : ["The server started, and has been up $up.", 'What kept the server from starting ' . ($runs ? 'again ' : '') . 'is put right.'],
            'room' => 'There is room in its storage again.',
            'left' => 'Every plugin can load again.',
            'waits' => $starts ? 'Nothing waits any more: the server is starting.' : ["Nothing waits any more: the server has been up $up.", 'Nothing waits any more.'],
        ];
    }

    public function render(): View
    {
        $status = $this->server->retrieveStatus();

        // Until Wings has begun what was pressed, it still answers with the state before it.
        if ($this->expects !== null) {
            $expected = ContainerStatus::from($this->expects);
            $begun = match ($expected) {
                ContainerStatus::Starting => !$status->isStartable(),
                ContainerStatus::Stopping => $status !== ContainerStatus::Running,
                default => $status->isOffline(),
            };
            if (($begun && time() >= $this->deaf) || time() > $this->until) {
                $this->expects = null;
                if ($expected === ContainerStatus::Starting && !$begun) {
                    $this->refused();
                }
            } else {
                $status = $expected;
            }
        }

        $standing = Standing::of($this->server);
        $ended = (bool) $standing?->ended;
        $bill = Bill::of($this->server, user());
        $busy = $this->expects !== null || $status->isStartingOrStopping();
        // The screen under it may have what the start was tried for, or what it ended on.
        if ($this->settling && !$busy) {
            $this->fell = $status->isStartable();
            $this->dispatch('livery-settled', running: $status === ContainerStatus::Running);
        }
        $away = $status === ContainerStatus::Missing;
        $up = $status === ContainerStatus::Running;
        if (!$busy && !$away) {
            // It went down or came up between two looks: by itself, or as someone else had it. The console hears so as it happens.
            if (!$this->settling && !$this->onConsole && $this->ran !== null && $this->ran !== $up) {
                $this->fell = $status->isStartable();
                $this->dispatch('livery-settled', running: $up);
            }
            $this->ran = $up;
        }
        if (!$away) {
            [$filled, $this->fills] = [$this->fills, Storage::room($this->server)];
            if ($filled !== null && $filled !== $this->fills) {
                $this->dispatch('livery-room', room: $this->fills);
            }
        }
        if ($this->onConsole && $this->away !== null && $this->away !== $away) {
            $this->dispatch('console-status');
        }
        $this->away = $away;
        $this->settling = $busy;
        $this->fell = $this->fell && !$busy;
        $this->holds($up);
        $this->notes();
        $free = !$this->held && $status !== ContainerStatus::Missing && time() >= $this->deaf;
        // A machine that doesn't answer for a moment hasn't said that the stop is over.
        if ($this->forcing && $status !== ContainerStatus::Stopping && !($away && !$this->held)) {
            $this->forcing = false;
            $this->went = $this->held ? '' : $this->ended();
            $this->dispatch('livery-goes-on', next: '.lv-head-close', title: '');
        }
        [$word, $color] = Power::of($this->server, $status);
        [$lost, $wait] = $this->forcing || $this->went !== '' ? Game::forced($this->server) : ['', ''];
        $may = fn (SubuserPermission $permission) => (bool) user()?->can($permission, $this->server);

        $this->accepts = $free && !$busy && $status->isStartable() && $may(SubuserPermission::ControlStart) && Eula::asks($this->server);

        $full = $free && !$standing && $status->isStartable() && Storage::full($this->server) !== null;
        $newer = $free && !$standing ? Newer::of($this->server, $status) : null;
        $held = Held::of($this->server);
        $fixes = $status->isStartable() && Fix::stands($this->server);
        $lead = !$standing && ($held || in_array($this->server->status, SetUpAgain::FAILED, true) || ($free && !$busy && $status->isStartable())) ? $this->lead() : [];

        // Players, whose first panel counts them, leaves them out here.
        $counts = $status === ContainerStatus::Running && $free && !str_ends_with($this->route, '.players');
        if (!$counts) {
            $this->playing = '';
        }

        $since = Power::since($this->server, $status) ?? ($full ? 'Stopped, as its storage is full' : null);

        return view('livery::server-head', [
            'counts' => $counts,
            'room' => $counts && !$this->counted && Players::counts($this->server),
            'word' => $word,
            'color' => $color,
            'tags' => $bill->tags,
            'also' => $standing?->also[0] ?? null,
            'owes' => $this->owes($bill),
            // While it is down, since when, and by whom, is more to know than what can wait.
            'down' => $status !== ContainerStatus::Running,
            // The console has what starts a server that is down too, once its game is updated.
            'main' => $busy || !$status->isStartable() || !($fixes || Login::refused($this->server) || ($this->onConsole && !$newer?->stays && $newer?->starts($status))),
            'lead' => $lead,
            'ahead' => $free && !$standing && $status === ContainerStatus::Running ? $this->ahead() : [],
            // One thing at a time: what is in the way of a start comes before what can wait.
            'left' => $standing || $this->held || $fixes ? null : $this->leaves(),
            'almost' => $free && !$standing && !in_array($this->screen(), ['console', 'files'], true) && Storage::room($this->server) === 'little' ? Storage::files($this->server, user()) : null,
            // What this tab may be sending, by the screen it is sent from: the way there, for whoever may open it.
            'sends' => $ended ? [] : array_filter([
                'worlds' => $this->screen() === 'worlds' ? null : ServerFiles::screen('worlds', $this->server),
                'add-ons' => $this->screen() === 'add-ons' ? null : ServerFiles::screen('add-ons', $this->server),
                'files' => $this->screen() !== 'files' && $may(SubuserPermission::FileRead) ? ListFiles::getUrl(panel: 'server', tenant: $this->server) : null,
            ]),
            'slow' => $free && !$this->onConsole && $status === ContainerStatus::Running && Ticks::slow($this->server),
            // Where its owner set it to stay on the version it runs, and can have it go on.
            'behind' => $newer?->stays ? [$newer->short(), Whose::changes(user(), $this->server) ? Settings::getUrl(tenant: $this->server) . '#software' : null] : null,
            'lost' => $lost,
            'wait' => $wait . ($this->restarts ? ' The restart then goes on, so the server starts again by itself.' : ''),
            'game' => Game::name($this->server),
            'address' => $ended ? null : Game::address($this->server),
            'port' => $ended ? null : Game::port($this->server),
            'since' => $since,
            'late' => $this->onConsole || $standing || $this->held || $away ? [] : $this->late($status, $word === 'Crashed'),
            'past' => $this->past($status, $since),
            'recalls' => $free && $status === ContainerStatus::Running && $this->recalls($status),
            // As its machine says it is, not as a press leads to: until it has begun, its log is that of the start before.
            'needs' => !$this->onConsole && $this->expects === null ? Login::of($this->server, $status)?->to : null,
            'owner' => $this->server->owner_id === user()?->id ? null : ($this->server->user ? People::name($this->server->user) : null),
            'act' => $standing?->act,
            'look' => match (true) {
                $standing !== null => $standing->soon ? '5s' : '30s',
                $busy, $this->fell => '2s',
                $this->awaiting, in_array($this->server->status, [ServerState::Installing, ServerState::RestoringBackup], true) && !$held?->waits => '5s',
                default => null,
            },
            // The console hears of it from the server's machine itself, while that is there.
            'rests' => !$this->onConsole || $away,
            'buttons' => $ended || $standing?->settles ? [] : array_filter([
                'start' => $may(SubuserPermission::ControlStart) ? ['Start', $free && !$busy && $status->isStartable()] : null,
                'restart' => $may(SubuserPermission::ControlRestart) ? ['Restart', $free && !$busy && $status === ContainerStatus::Running] : null,
                'stop' => $may(SubuserPermission::ControlStop)
                    ? ['Stop', $free && (in_array($status, [ContainerStatus::Running, ContainerStatus::Starting], true) || ($status->isStartable() && Power::returns($this->server)))] : null,
            ]),
            'stopping' => $free && $status === ContainerStatus::Stopping && $may(SubuserPermission::ControlStop),
            // A phone has two places for the three: Stop in one, and in the other Start or Restart, whichever the server can
            // take or is on its way to take, so no button comes where another was pressed. This one is left out there.
            'spare' => !$may(SubuserPermission::ControlStart) || !$may(SubuserPermission::ControlRestart) ? null
                : (in_array($status, [ContainerStatus::Running, ContainerStatus::Starting, ContainerStatus::Restarting, ContainerStatus::Stopping], true) ? 'start' : 'restart'),
        ]);
    }
}
