<?php

declare(strict_types=1);

namespace Suprsonic\YouTube;

/** What is known of a video. */
class VideoInfo
{
    public ?string $id;
    public ?string $url;
    public ?string $title;
    public ?string $channelTitle;
    public ?int $durationSeconds;
    public ?int $viewCount;
    public ?string $thumbnailUrl;
    public ?\DateTimeImmutable $uploadDate;

    /** @internal
     *  @param array<string, mixed> $told */
    public function __construct(array $told)
    {
        $this->url = $told['url'] ?? null;
        $this->id = $told['id'] ?? null;
        $this->title = $told['title'] ?? null;
        $this->channelTitle = $told['uploader'] ?? null;
        $this->durationSeconds = isset($told['duration_seconds']) ? (int) round((float) $told['duration_seconds']) : null;
        $this->viewCount = isset($told['view_count']) ? (int) $told['view_count'] : null;
        $this->thumbnailUrl = $told['thumbnail_url'] ?? null;
        $this->uploadDate = isset($told['upload_date']) ? (date_create_immutable((string) $told['upload_date']) ?: null) : null;
    }
}
