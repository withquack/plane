<?php

namespace QuackHost\Livery;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A start or a restart that was asked for and isn't made, as it would cost what can't be had back, or as what goes with it can't
 * be done just now. The server stays as it is, up or down. What keeps it is said in full, to whoever pressed: "Goose Guard isn't
 * on the server, and without it every item from it in the world is lost for good." It is no fault, so no log keeps it.
 */
final class Withheld extends HttpException
{
    public function __construct(string $why)
    {
        parent::__construct(409, $why);
    }
}
