<?php

declare(strict_types=1);

namespace Suprsonic\YouTube\Exception;

/** No API key was given, and SUPRSONIC_API_KEY is not set. */
class NoKeyException extends YouTubeException
{
}
