<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/** Sends a file on to the browser as it comes in, so a visitor can watch or save it from your own address. */
class YouTubeStreamer
{
    /** @param string|null $saveAs a name has the browser save the file; without one it plays */
    public function stream(string $url, ?string $saveAs = null): void
    {
        $curl = curl_init($url) ?: throw new \RuntimeException('curl could not start');
        $passed = ['content-type', 'content-length', 'accept-ranges', 'content-range', 'last-modified', 'etag'];
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_BUFFERSIZE => 256 * 1024, CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_HTTPHEADER => isset($_SERVER['HTTP_RANGE']) ? ['Range: ' . $_SERVER['HTTP_RANGE']] : [],
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use ($passed): int {
                if (preg_match('#^HTTP/[\d.]+\s+(\d+)#', $line, $status)) {
                    http_response_code((int) $status[1]);
                } elseif (in_array(strtolower(strtok($line, ':') ?: ''), $passed, true)) {
                    header(trim($line));
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($curl, string $bytes): int {
                echo $bytes;
                flush();

                return strlen($bytes);
            },
        ]);
        if ($saveAs !== null) {
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($saveAs));
        }
        curl_exec($curl);
    }
}
