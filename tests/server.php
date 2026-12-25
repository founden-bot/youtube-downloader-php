<?php

/** Stands in for Suprsonic's API and its storage. Every ask is written to the file ASKED names. */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = 'http://' . $_SERVER['HTTP_HOST'];
$film = str_repeat('0123456789abcdef', 20000);
if (str_starts_with($path, '/files/')) {
    $from = preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $range) ? (int) $range[1] : 0;
    $to = isset($range[2]) && $range[2] !== '' ? (int) $range[2] : strlen($film) - 1;
    file_put_contents(getenv('ASKED'), json_encode(['file' => $path, 'range' => $_SERVER['HTTP_RANGE'] ?? null]) . "\n", FILE_APPEND);
    if ($range) {
        http_response_code(206);
        header('Content-Range: bytes ' . "{$from}-{$to}/" . strlen($film));
    }
    header('Content-Type: video/mp4');
    header('Content-Length: ' . ($to - $from + 1));
    // The first connection of /files/breaks.mp4 ends half way, as a dropped one does.
    echo $path === '/files/breaks.mp4' && !$from ? substr($film, 0, 100000) : substr($film, $from, $to - $from + 1);

    return;
}
$body = json_decode(file_get_contents('php://input'), true);
file_put_contents(getenv('ASKED'), json_encode(['path' => $path, 'body' => $body, 'key' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'agent' => $_SERVER['HTTP_USER_AGENT'] ?? '']) . "\n", FILE_APPEND);
$say = function (array $data, int $credits = 0): void {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $data, 'error' => null, 'credits_used' => $credits]);
};
$url = $body['url'] ?? '';
$file = ['status' => 'done', 'download_url' => "{$root}/files/" . (str_contains($url, 'breaks') ? 'breaks.mp4' : 'zoo.mp4'), 'filename' => 'Me_at_the_zoo.mp4', 'title' => 'Me at the zoo'];
match (true) {
    $path === '/v1/webhooks/secret' => $say(['secret' => 'whsec_' . base64_encode('a secret')]),
    $path === '/v1/video/info' && isset($body['max_videos']) => $say(['title' => 'A list', 'videos' => [['id' => 'jNQXAC9IVRw', 'url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw', 'title' => 'Me at the zoo', 'duration_seconds' => 19.0]]], 1),
    $path === '/v1/video/info' => $say(['title' => 'Me at the zoo', 'duration_seconds' => 19, 'uploader' => 'jawed', 'view_count' => 452548881, 'upload_date' => '2005-04-24'], 1),
    isset($body['webhook_url']) => $say(['status' => 'processing', 'job_id' => 'vdl_hook', 'retry_after_seconds' => 20]),
    isset($body['job_id']) => $say($file, 3),
    str_contains($url, 'aLongVideo1') => $say(['status' => 'processing', 'job_id' => 'vdl_long', 'retry_after_seconds' => 1]),
    str_contains($url, 'goneVideo11') => print(json_encode(['success' => false, 'data' => null, 'error' => ['status' => 404, 'code' => 'video_not_found', 'detail' => 'YouTube has no video at this link.', 'is_retriable' => false]])),
    str_contains($url, 'noCredits11') => print(json_encode(['success' => false, 'data' => null, 'error' => ['status' => 402, 'code' => 'insufficient_credits', 'detail' => 'This needs 3 credits.', 'payment_url' => 'https://suprsonic.ai/plans?pack=9']])),
    default => $say($file, 3),
};
