<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/** The files a video can be had as. */
class DownloadOptions
{
    private ?VideoInfo $told = null;

    /**
     * @internal
     * @param StreamFormat[] $formats
     * @param \Closure(): VideoInfo $info
     */
    public function __construct(private array $formats, private \Closure $info)
    {
    }

    /** @return StreamFormat[] */
    public function getAllFormats(): array
    {
        return $this->formats;
    }

    /**
     * Picture and sound in one file, 720p first.
     *
     * @return StreamFormat[]
     */
    public function getCombinedFormats(): array
    {
        return array_values(array_filter($this->formats, fn (StreamFormat $one) => str_starts_with((string) $one->mimeType, 'video')));
    }

    public function getFirstCombinedFormat(): ?StreamFormat
    {
        return $this->getCombinedFormats()[0] ?? null;
    }

    /** The combined file of a height, such as 1080. */
    public function getByHeight(int $height): ?StreamFormat
    {
        foreach ($this->getCombinedFormats() as $one) {
            if ($one->height === $height) {
                return $one;
            }
        }

        return null;
    }

    /** @return StreamFormat[] */
    public function getAudioFormats(): array
    {
        return array_values(array_filter($this->formats, fn (StreamFormat $one) => str_starts_with((string) $one->mimeType, 'audio')));
    }

    /**
     * Pictures without sound: there are none, every video file here has its sound.
     *
     * @return StreamFormat[]
     */
    public function getVideoFormats(): array
    {
        return [];
    }

    /** Title, length, channel and views (1 credit, once). */
    public function getInfo(): VideoInfo
    {
        return $this->told ??= ($this->info)();
    }
}
