<?php

namespace QuackHost\Livery;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\HtmlString;
use stdClass;

/**
 * What a key can ask, request by request, in words: resources/api-requests.json, in the order of a server's own tabs and by
 * their names. The page beside the API keys shows it (Pages\ApiRequests), and the panel's own file of its API, for programs,
 * has these requests and no others, in the same words (/docs/api/client.json).
 *
 * Each has
 *  - words, method and address, which goes after the API's own, and the permission it takes of somebody on a server's staff;
 *  - says, what there is to know before it is sent, and final where it can't be undone;
 *  - takes, what is sent with it, by name: in the address where it says so, otherwise in the body, of which sends (or text,
 *    where that isn't JSON) is an example;
 *  - gives, what comes back: in words, with the status where it isn't 200, its fields by name, and an example, which is its
 *    own, or another request's: one of that, or a list with it.
 * In its words `this` is code, [this](#id) leads to another request, and {panel} is the panel's own address.
 *
 * What Pelican's API has besides is what no screen here offers. tests/api-requests.php names each of those, and asks every one
 * that is listed, so neither says anything that isn't so once a new Pelican is in.
 */
final class Requests
{
    /**
     * The panel's own pages on its API, and what has their place. They were drawn by a script from somebody else's servers,
     * which came with the reader's login and could have sent anything with it. The admin side's API has no page here, only its
     * list as a file.
     */
    private const MOVED = [
        'docs/api' => '/api-keys/requests',
        'docs/api/client' => '/api-keys/requests',
        'docs/api/application' => '/docs/api/application.json',
    ];

    public static function boot(): void
    {
        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            if ($to = self::MOVED[$event->route->uri()] ?? null) {
                throw new HttpResponseException(redirect($to));
            }
        });

        app()->booted(function () {
            $docs = Scramble::getGeneratorConfig('client');
            $listed = $docs->routes();
            $docs->routes(fn (Route $route) => $listed($route) && self::of($route) !== null);
            $docs->withOperationTransformers(fn (Operation $operation, RouteInfo $asked) => self::tell($operation, self::of($asked->route)));
        });
    }

    /** The same words in the panel's own file, and what is sent with one of them where the panel has no rules for that. */
    private static function tell(Operation $operation, stdClass $one): void
    {
        $operation->summary($one->words)->description(str_replace(['{panel}', '](#'], [self::panel(), '](' . self::panel() . '/api-keys/requests#'], $one->says));
        $sent = array_filter($one->takes, fn (stdClass $field) => ($field->in ?? '') !== 'address');
        if ($sent === [] || $operation->requestBodyObject !== null) {
            return;
        }

        $body = new ObjectType();
        foreach ($sent as $field) {
            $kind = match ($field->kind) {
                'number' => new IntegerType(),
                default => new StringType(),
            };
            $body->addProperty($field->name, $kind->setDescription($field->words));
        }
        $body->setRequired(array_column(array_filter($sent, fn (stdClass $field) => !($field->optional ?? false)), 'name'));
        $operation->addRequestBodyObject(RequestBodyObject::make()->required()->setContent('application/json', Schema::fromType($body)));
    }

    /** @return stdClass[] each a group with its id, its name, who may, and its requests */
    public static function groups(): array
    {
        return once(fn () => json_decode((string) file_get_contents(plugin_path('livery', 'resources', 'api-requests.json')), flags: JSON_THROW_ON_ERROR)->groups);
    }

    /** @return array<string, stdClass> every request, by its id */
    public static function all(): array
    {
        return once(fn () => collect(self::groups())->flatMap(fn (stdClass $group) => $group->requests)->keyBy('id')->all());
    }

    /** Where the API is. */
    public static function address(): string
    {
        return self::panel() . '/api/client';
    }

    /** Which of these a route answers, if any. */
    private static function of(Route $route): ?stdClass
    {
        return self::routes()[self::known($route->methods()[0], $route->uri())] ?? null;
    }

    /** @return array<string, stdClass> each by its method and address, as the panel's routes have them */
    private static function routes(): array
    {
        return once(fn () => collect(self::all())->keyBy(fn (stdClass $one) => self::known($one->method, "api/client$one->address"))->all());
    }

    /** What is in braces is called otherwise here and there: {server}, {server:uuid}. */
    private static function known(string $method, string $uri): string
    {
        return "$method " . preg_replace('/\{[^}]+\}/', '{}', trim($uri, '/'));
    }

    /** An example of what is sent with it, or nothing. */
    public static function sent(stdClass $request): string
    {
        return isset($request->sends) ? self::json($request->sends) : $request->text ?? '';
    }

    /** An example of what comes back, or nothing. */
    public static function given(stdClass $request): string
    {
        $gives = $request->gives;
        $of = fn (string $id) => self::all()[$id]->gives->example;
        // What there is besides one of them, no list has of each.
        $each = fn (string $id) => array_diff_key(get_object_vars($of($id)), ['meta' => true]);

        return match (true) {
            isset($gives->example) => self::json($gives->example),
            isset($gives->one) => self::json($of($gives->one)),
            isset($gives->list) => self::json(['object' => 'list', 'data' => [$each($gives->list)], ...(isset($gives->meta) ? ['meta' => $gives->meta] : [])]),
            default => $gives->text ?? '',
        };
    }

    /** What kind one of the things it takes is, where that goes, and whether it can be left out. */
    public static function kind(stdClass $field): string
    {
        return ucfirst($field->kind) . (($field->in ?? '') === 'address' ? ' in the address' : '') . ($field->optional ?? false ? ', can be left out' : '');
    }

    /** Words of the list's, as a page has them. */
    public static function words(string $words): HtmlString
    {
        return new HtmlString((string) preg_replace(
            ['/`([^`]+)`/', '/\[([^\]]+)\]\((#[a-z-]+)\)/'],
            ['<code class="lv-mono">$1</code>', '<a class="lv-link" href="$2">$1</a>'],
            e(str_replace('{panel}', self::panel(), $words)),
        ));
    }

    /** An address that goes on under itself after a slash, where its line is too short for it. */
    public static function breaking(string $address): HtmlString
    {
        return new HtmlString(preg_replace('~(?<=.)/~', '/<wbr>', e($address)));
    }

    /** Two spaces a step, so what is deep in it still has room on a phone. */
    public static function json(mixed $value): string
    {
        $json = str_replace('{panel}', self::panel(), json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return (string) preg_replace_callback('/^ +/m', fn (array $in) => str_repeat(' ', intdiv(strlen($in[0]), 2)), $json);
    }

    private static function panel(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}
