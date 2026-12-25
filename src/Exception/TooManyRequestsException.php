<?php

declare(strict_types=1);

namespace Suprsonic\YouTube\Exception;

/** The file was not ready in time. Asked for again it goes on, and is charged once. */
class TooManyRequestsException extends YouTubeException
{
}
