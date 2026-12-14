<?php

declare(strict_types=1);

namespace SmileCore\Cli\Support;

/**
 * Documented exit codes (blueprint §7.2). These values are public contract: CI scripts
 * branch on them, so they must not change within a major version.
 */
final class ExitCode
{
    public const SUCCESS = 0;

    public const FAILURE = 1;

    public const USAGE = 2;

    public const CONFIG = 3;

    public const DATABASE = 4;

    public const VALIDATION = 5;

    public const NOT_FOUND = 6;

    public const CONFLICT = 7;

    public const PRECONDITION = 8;

    public const CANCELLED = 130;
}
