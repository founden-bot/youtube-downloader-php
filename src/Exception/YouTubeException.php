<?php

declare(strict_types=1);

namespace Suprsonic\YouTube\Exception;

/** The video did not come, for the reason in the message. Nothing was charged. */
class YouTubeException extends \Exception
{
    /**
     * @param string|null $errorCode  why, as a word your code can read, such as video_private (https://suprsonic.ai/apis/video-download#error-codes)
     * @param string|null $paymentUrl where to buy credits, when there were not enough
     * @param bool        $retriable  whether asking again can help
     */
    final public function __construct(string $message = '', int $status = 0, ?\Throwable $previous = null,
        public readonly ?string $errorCode = null, public readonly ?string $paymentUrl = null, public readonly bool $retriable = false)
    {
        parent::__construct($message, $status, $previous);
    }
}
