<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/**
 * One file of a video. The file is made, and charged, when `url` is first read or it is downloaded, so listing the
 * formats or turning them into JSON costs nothing.
 *
 * @property-read string $url where the finished file is, for one hour
 */
class StreamFormat implements \JsonSerializable
{
    public ?string $mimeType;
    public ?int $height;
    public ?string $qualityLabel;
    public ?string $audioQuality;
    /** The file's size in bytes, known once it is made. */
    public ?string $contentLength = null;

    /** @var array<string, mixed> */
    private array $made = [];
    private int $madeAt = 0;

    /** @internal */
    public function __construct(private ?Api $api, private string $video, public ?int $itag, public ?string $quality, private string $format)
    {
        $sound = $format !== 'mp4';
        $this->height = !$sound && is_numeric($quality) ? (int) $quality : null;
        $this->qualityLabel = $this->height ? "{$this->height}p" : null;
        $this->mimeType = $sound ? ($format === 'mp3' ? 'audio/mpeg' : 'audio/mp4; codecs="mp4a.40.2"') : 'video/mp4; codecs="avc1.640028, mp4a.40.2"';
        $this->audioQuality = 'AUDIO_QUALITY_MEDIUM';
    }

    /** @internal A file YouTube itself gives. */
    public static function free(string $url, int $itag, int $height): self
    {
        $one = new self(null, $url, $itag, (string) $height, 'mp4');
        $one->made = ['download_url' => $url, 'credits_used' => 0];

        return $one;
    }

    public function __get(string $name): mixed
    {
        if ($name === 'url') {
            return $this->made()['download_url'];
        }
        trigger_error('Undefined property: ' . self::class . "::\${$name}", E_USER_WARNING);

        return null;
    }

    public function __isset(string $name): bool
    {
        return $name === 'url';
    }

    /** Saves the file as `$to`, or into the folder `$to` under the video's title, and answers with its path. */
    public function download(string $to = '.'): string
    {
        $made = $this->made();
        if (is_dir($to) || str_ends_with($to, '/')) {
            $to = rtrim($to, '/') . '/' . basename((string) ($made['filename'] ?? "video.{$this->format}"));
        }
        if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0777, true) && !is_dir(dirname($to))) {
            throw new \RuntimeException(dirname($to) . ' cannot be made');
        }
        Api::save($made['download_url'], $to);
        $this->contentLength = (string) filesize($to);

        return $to;
    }

    /** What the file cost: 0 when it was asked for within the hour, or when YouTube gave it. */
    public function getCredits(): int
    {
        return (int) ($this->made()['credits_used'] ?? 0);
    }

    public function getCleanMimeType(): ?string
    {
        return trim((string) preg_replace('/;.*/', '', (string) $this->mimeType));
    }

    public function hasRateBypass(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'itag' => $this->itag, 'mimeType' => $this->mimeType, 'height' => $this->height, 'quality' => $this->quality,
            'qualityLabel' => $this->qualityLabel, 'audioQuality' => $this->audioQuality, 'contentLength' => $this->contentLength,
            'url' => $this->made['download_url'] ?? null,
        ], fn ($value) => $value !== null);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @return array<string, mixed> */
    private function made(): array
    {
        // A link is good for an hour; asking for the same file again within the day makes a new one of it.
        if (!$this->made || ($this->api && time() - $this->madeAt > 55 * 60)) {
            assert($this->api !== null);
            $this->made = $this->api->ask('video/download', ['url' => $this->video, 'format' => $this->format] + ($this->quality ? ['quality' => $this->quality] : []));
            $this->madeAt = time();
        }

        return $this->made;
    }
}
