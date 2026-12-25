<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/** Takes the settings the other library needs (setCookieFile, setUserAgent, setProxy, consentCookies) and sends none on. */
class Browser
{
    /** @param array<mixed> $arguments */
    public function __call(string $name, array $arguments): self
    {
        return $this;
    }
}
