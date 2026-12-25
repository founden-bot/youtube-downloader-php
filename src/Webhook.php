<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/** What your server gets when a download asked for with sendTo() ends (https://www.standardwebhooks.com). */
class Webhook
{
    /**
     * The delivery, once its signature is right and it is not older than five minutes. `type` is video.download.done, with
     * the file's link in `data.download_url`, or video.download.failed, with the reason in `error`.
     *
     * @param string               $body    the request's body as it came: file_get_contents('php://input'), or $request->getContent()
     * @param array<string, mixed> $headers getallheaders(), or $request->headers->all()
     * @param string               $secret  YouTubeDownloader::getWebhookSecret(), kept in your settings
     * @return array<string, mixed>
     */
    public static function read(string $body, array $headers, string $secret): array
    {
        $headers = array_change_key_case($headers);
        [$id, $time, $signed] = array_map(function (string $name) use ($headers): string {
            $value = $headers[$name] ?? '';

            return (string) (is_array($value) ? ($value[0] ?? '') : $value);
        }, ['webhook-id', 'webhook-timestamp', 'webhook-signature']);
        $right = 'v1,' . base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$body}", (string) base64_decode((string) preg_replace('/^whsec_/', '', $secret)), true));
        foreach (explode(' ', $signed) as $one) {
            if (hash_equals($right, $one) && abs(time() - (int) $time) <= 300) {
                return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            }
        }
        throw new \UnexpectedValueException('This delivery is not signed by Suprsonic, or it is older than five minutes');
    }
}
