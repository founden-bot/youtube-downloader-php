<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/**
 * athlon1600/youtube-downloader's `YouTubeDownloader`, with the files coming through Suprsonic (https://suprsonic.ai).
 *
 * YouTube refuses most servers ("Sign in to confirm you're not a bot"), and it keeps picture and sound apart above 360p.
 * Here the same calls give one MP4 with both. The file is fetched by Suprsonic's API, which charges only for one that
 * arrives. The key is read from SUPRSONIC_API_KEY, or given here.
 */
class YouTubeDownloader
{
    public const VERSION = '0.1.0';

    /** Best for most uses first: `getFirstCombinedFormat()` is the 720p file. The numbers are YouTube's own. */
    private const SIZES = [720 => 22, 1080 => 37, 480 => 59, 360 => 18];

    private Api $api;

    /**
     * @param string|null $key   Your API key. SUPRSONIC_API_KEY is read where none is given.
     * @param object|null $first `new \YouTube\YouTubeDownloader()`, asked first where YouTube lets your server in. What it gets is free.
     */
    public function __construct(?string $key = null, private ?object $first = null, string $api = Api::ADDRESS)
    {
        $this->api = new Api($key, $api);
    }

    /**
     * The files a video can be had as. Choosing is free: a file is made, and charged, when its `url` is first read or it
     * is downloaded.
     *
     * @param array<mixed> $extra accepted and not used
     */
    public function getDownloadLinks(string $video, array $extra = []): DownloadOptions
    {
        $link = self::link($video);
        if ($theirs = $this->free($video)) {
            return $theirs;
        }
        $formats = [];
        foreach (self::SIZES as $height => $itag) {
            $formats[] = new StreamFormat($this->api, $link, $itag, (string) $height, 'mp4');
        }
        $formats[] = new StreamFormat($this->api, $link, 140, null, 'm4a');

        return new DownloadOptions($formats, fn (): VideoInfo => $this->getVideoInfo($link));
    }

    /**
     * Saves a video, or its sound, and answers with the file's path.
     *
     * @param string $to      a file, or a folder: the file is then named after the video
     * @param string $quality 360, 480, 720, 1080 or best. A smaller video comes at the size it has.
     * @param string $format  mp4, or mp3 or m4a for the sound alone
     */
    public function download(string $video, string $to = '.', string $quality = '720', string $format = 'mp4'): string
    {
        return (new StreamFormat($this->api, self::link($video), null, $format === 'mp4' ? $quality : null, $format))->download($to);
    }

    /**
     * Has the file's link sent to your own server when it is ready, so nothing here waits: read what arrives with
     * Webhook::read(). Answers at once with the job's id.
     */
    public function sendTo(string $webhookUrl, string $video, string $quality = '720', string $format = 'mp4'): string
    {
        $answer = $this->api->ask('video/download', [
            'url' => self::link($video), 'quality' => $quality, 'format' => $format, 'webhook_url' => $webhookUrl,
        ], wait: false);

        return (string) $answer['job_id'];
    }

    /** What Webhook::read() checks a delivery with. It is your account's own, and stays the same. */
    public function getWebhookSecret(): string
    {
        return (string) $this->api->ask('webhooks/secret', null)['secret'];
    }

    /** Title, length, channel, views and date (1 credit). */
    public function getVideoInfo(string $video): VideoInfo
    {
        return new VideoInfo($this->api->ask('video/info', ['url' => self::link($video)]));
    }

    /**
     * The videos of a playlist, a channel or a TikTok account, up to its first 200 (1 credit for the whole list).
     *
     * @return VideoInfo[]
     */
    public function getPlaylistVideos(string $url, int $most = 200): array
    {
        $answer = $this->api->ask('video/info', ['url' => $url, 'max_videos' => max(1, min(200, $most))]);

        return array_map(fn (array $one) => new VideoInfo($one), $answer['videos'] ?? []);
    }

    /** Cookies, user agents and proxies are accepted, not needed and never sent on. */
    public function getBrowser(): Browser
    {
        return new Browser();
    }

    private static function link(string $video): string
    {
        $video = trim($video);
        if (preg_match('/^[\w-]{11}$/', $video)) {
            return "https://www.youtube.com/watch?v={$video}";
        }
        if (!preg_match('#^(https?://)?[^\s/]+\.[^\s/]+/\S+#i', $video)) {
            throw new \InvalidArgumentException("Invalid Video ID: {$video}");
        }

        return $video;
    }

    /** What the other library got by itself, when its file really answers. */
    private function free(string $video): ?DownloadOptions
    {
        if (!$this->first || !method_exists($this->first, 'getDownloadLinks')) {
            return null;
        }
        try {
            $theirs = $this->first->getDownloadLinks($video);
            $formats = [];
            foreach ($theirs->getCombinedFormats() as $one) {
                if ($one->url && Api::answers($one->url)) {
                    $formats[] = StreamFormat::free($one->url, (int) $one->itag, (int) $one->height);
                }
            }
            $told = $theirs->getInfo();
        } catch (\Throwable) { // refused, blocked or broken: whichever it is, the file comes through Suprsonic
            return null;
        }

        return $formats ? new DownloadOptions($formats, fn (): VideoInfo => new VideoInfo([
            'title' => $told->title ?? null, 'duration_seconds' => $told->durationSeconds ?? null,
            'uploader' => $told->channelTitle ?? null, 'view_count' => $told->viewCount ?? null,
        ])) : null;
    }
}
