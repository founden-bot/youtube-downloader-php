<?php

declare(strict_types=1);

namespace Suprsonic\YouTube\Exception;

/** The site has no such video: it was deleted, made private, or the link is wrong. */
class VideoNotFoundException extends YouTubeException
{
}
