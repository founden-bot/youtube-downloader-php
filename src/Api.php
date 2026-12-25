<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

use Suprsonic\YouTube\Exception\NoKeyException;
use Suprsonic\YouTube\Exception\TooManyRequestsException;
use Suprsonic\YouTube\Exception\UnreachableException;
use Suprsonic\YouTube\Exception\VideoNotFoundException;
use Suprsonic\YouTube\Exception\YouTubeException;

/** @internal One question to Suprsonic, and one file brought home. */
class Api
{
    public const ADDRESS = 'https://suprsonic.ai/v1';
    private const KEY_PAGE = 'https://suprsonic.ai/get-api-key?utm_source=packagist&utm_medium=package';
    /** One ask waits this long for a file to be made; a later ask goes on with the same one. */
    private const LONGEST_WAIT = 20 * 60;
    private const TRIES = 4;

    public function __construct(private ?string $key, private string $address = self::ADDRESS)
    {
    }

    /**
     * A long video is asked for again until its file is ready: asking is free, and asking again for the same file never
     * starts or charges a second one.
     *
     * @param array<string, mixed>|null $body null reads instead of asks
     * @return array<string, mixed>
     */
    public function ask(string $path, ?array $body, bool $wait = true): array
    {
        $until = time() + self::LONGEST_WAIT;
        for ($failures = 0; ;) {
            $answer = $this->once($path, $body);
            if ($answer === null) {
                if (++$failures >= self::TRIES) {
                    throw new UnreachableException('Suprsonic could not be reached');
                }
                sleep(2 * $failures);
                continue;
            }
            $data = $answer['data'] ?? [];
            $error = $answer['error'] ?? [];
            if ($answer['success'] ?? false) {
                if (!$wait || ($data['status'] ?? '') !== 'processing') {
                    return $data + ['credits_used' => $answer['credits_used'] ?? 0];
                }
                $pause = (int) ($data['retry_after_seconds'] ?? 20);
                $body = isset($data['job_id']) ? ['job_id' => $data['job_id']] : $body;
            } elseif (($error['status'] ?? 0) === 429) {
                $pause = (int) ($error['retry_after_seconds'] ?? 60);
            } else {
                throw self::refusal($error);
            }
            if (time() + $pause > $until) {
                throw new TooManyRequestsException('Suprsonic did not have the file ready in time. Ask for the same video again: it is kept for you, and charged once');
            }
            sleep($pause);
        }
    }

    /** @param array<string, mixed>|null $body
     *  @return array<string, mixed>|null null where nothing readable came back */
    private function once(string $path, ?array $body): ?array
    {
        $curl = self::curl("{$this->address}/{$path}", 300);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => [
            "Authorization: Bearer {$this->key()}", 'Content-Type: application/json',
        ]] + ($body === null ? [] : [CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR)]));
        $said = curl_exec($curl);
        $answer = is_string($said) ? json_decode($said, true) : null;

        return is_array($answer) && isset($answer['success']) ? $answer : null;
    }

    private function key(): string
    {
        $key = trim($this->key ?: (string) ($_ENV['SUPRSONIC_API_KEY'] ?? $_SERVER['SUPRSONIC_API_KEY'] ?? (getenv('SUPRSONIC_API_KEY') ?: '')));
        if ($key === '') {
            throw new NoKeyException('This needs a key: set SUPRSONIC_API_KEY to one from ' . self::KEY_PAGE . ' (25 free credits, 3 a video, 2 its sound)');
        }

        return $key;
    }

    /** @param array<string, mixed> $error */
    private static function refusal(array $error): YouTubeException
    {
        $said = trim((string) ($error['detail'] ?? $error['title'] ?? 'it gave no reason'));
        $pay = $error['payment_url'] ?? null;
        $code = $error['code'] ?? null;
        if ($pay && !str_contains($said, $pay)) {
            $said .= " {$pay}";
        }
        if (in_array($error['status'] ?? 0, [401, 403], true) && !$code) {
            $said = "Suprsonic refused the API key: {$said}";
        }
        $kind = in_array($code, ['video_not_found', 'video_private'], true) ? VideoNotFoundException::class : YouTubeException::class;

        return new $kind($said, (int) ($error['status'] ?? 0), errorCode: $code, paymentUrl: $pay, retriable: (bool) ($error['is_retriable'] ?? false));
    }

    /** Brings a file home, from where it stopped when the connection breaks. */
    public static function save(string $url, string $path): void
    {
        $part = "{$path}.part";
        $file = @fopen($part, 'wb') ?: throw new \RuntimeException("{$part} cannot be written");
        $got = 0;
        $write = function ($curl, string $bytes) use ($file, &$got): int {
            $wrote = (int) fwrite($file, $bytes);
            $got += $wrote;

            return $wrote;
        };
        for ($breaks = 0; $breaks <= 5; ) {
            $before = $got;
            $curl = self::curl($url, 0);
            curl_setopt_array($curl, [CURLOPT_WRITEFUNCTION => $write, CURLOPT_FAILONERROR => true, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 60]
                + ($got ? [CURLOPT_RANGE => "{$got}-"] : []));
            if (curl_exec($curl) && $got > 0) {
                fclose($file);
                rename($part, $path);

                return;
            }
            $breaks = $got > $before ? 1 : $breaks + 1;
            sleep($breaks);
        }
        fclose($file);
        unlink($part);
        throw new UnreachableException('The file could not be read to its end. Asked for again within an hour, it is free');
    }

    /** Whether a link gives bytes, by its first one. */
    public static function answers(string $url): bool
    {
        $curl = self::curl($url, 20);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_RANGE => '0-0']);

        return curl_exec($curl) !== false && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 206;
    }

    private static function curl(string $url, int $seconds): \CurlHandle
    {
        $curl = curl_init($url) ?: throw new \RuntimeException('curl could not start');
        curl_setopt_array($curl, [
            CURLOPT_USERAGENT => 'youtube-downloader-php/' . YouTubeDownloader::VERSION, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => $seconds,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        ]);

        return $curl;
    }
}
