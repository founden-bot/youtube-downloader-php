<?php

/**
 * What PHP's YouTube libraries bring home from this machine: eight public videos, the first 200 KB of each file.
 * Run by hand on cloud servers (.github/workflows/measure.yml). Without a Suprsonic key the last row is left out.
 * The library to compare with is installed beside this one: athlon1600/youtube-downloader, or its copy that is still kept up,
 * kclauhk/youtube-downloader. Both use the same class names, so one at a time.
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);
require __DIR__ . '/../vendor/autoload.php';

const VIDEOS = ['jNQXAC9IVRw', 'aqz-KE-bpKQ', 'dQw4w9WgXcQ', 'k5Z7sFwFF7Q', 'UF8uR6Z6KLc', 'arj7oStGLkU', 'YE7VzlLtp-4', 'LXb3EKWsInQ'];

/** Reads the first 200 KB of a file, or says why there are none. */
function begins(?string $url): void
{
    if (!$url) {
        throw new RuntimeException('no address for a file');
    }
    $size = 0;
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => true, CURLOPT_FAILONERROR => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_WRITEFUNCTION => function ($curl, string $part) use (&$size): int {
            $size += strlen($part);

            return $size >= 200_000 ? -1 : strlen($part);
        }]);
    curl_exec($curl);
    if (!$size) {
        throw new RuntimeException(curl_error($curl) ?: 'an empty file');
    }
}

$rows = [];
foreach (['athlon1600/youtube-downloader', 'kclauhk/youtube-downloader'] as $library) {
    if (!Composer\InstalledVersions::isInstalled($library)) {
        continue;
    }
    $named = $library . ' ' . Composer\InstalledVersions::getPrettyVersion($library) . ' with php-curl-client '
        . Composer\InstalledVersions::getPrettyVersion('athlon1600/php-curl-client');
    $links = fn (string $id) => (new YouTube\YouTubeDownloader())->getDownloadLinks("https://www.youtube.com/watch?v={$id}");
    $rows["{$named}, picture and sound"] = fn (string $id) => begins($links($id)->getFirstCombinedFormat()?->url);
}
if (getenv('SUPRSONIC_API_KEY')) {
    $rows['suprsonic/youtube-downloader ' . Suprsonic\YouTube\YouTubeDownloader::VERSION . ', picture and sound'] =
        fn (string $id) => begins((new Suprsonic\YouTube\YouTubeDownloader())->getDownloadLinks($id)->getFirstCombinedFormat()?->url);
}
$summary = "| Library | Arrived |\n|---|---|\n";
foreach ($rows as $name => $get) {
    $arrived = 0;
    $said = [];
    foreach (VIDEOS as $id) {
        try {
            $get($id);
            $arrived++;
            $said[] = "{$id}: arrived";
        } catch (Throwable $why) {
            $said[] = "{$id}: " . (new ReflectionClass($why))->getShortName() . ' ' . mb_substr((string) preg_replace('/\s+/', ' ', $why->getMessage()), 0, 160);
        }
    }
    $line = "| {$name} | {$arrived} of 8 |";
    echo $line, "\n    ", implode("\n    ", $said), "\n";
    $summary .= "{$line}\n";
}
if ($file = getenv('GITHUB_STEP_SUMMARY')) {
    file_put_contents($file, $summary, FILE_APPEND);
}
