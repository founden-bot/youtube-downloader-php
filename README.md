# YouTube downloader for PHP and Laravel, also on servers

The `YouTubeDownloader` of [athlon1600/youtube-downloader](https://packagist.org/packages/athlon1600/youtube-downloader), giving one
MP4 with picture and sound, also on servers.

Code that got a video's link with it for years now stops with one of these:

```
Error: Call to a member function getPlayabilityStatusReason() on null
YouTube\Exception\VideoNotFoundException
YouTube\Exception\YouTubeException: Sign in to confirm you're not a bot
Fatal error: Declaration of YouTube\Browser::setUserAgent(string $agent): void must be compatible with Curl\BrowserClient::setUserAgent($user_agent): void
```

Change one line, and the rest of your code stays as it is:

```diff
- use YouTube\YouTubeDownloader;
+ use Suprsonic\YouTube\YouTubeDownloader;
```

```php
use Suprsonic\YouTube\YouTubeDownloader;

$youtube = new YouTubeDownloader();
$links = $youtube->getDownloadLinks('https://www.youtube.com/watch?v=aqz-KE-bpKQ');
echo $links->getFirstCombinedFormat()->url;   // one MP4 with picture and sound
```

Or save the file at once:

```php
$path = $youtube->download('https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'videos/');                  // 720p MP4
$path = $youtube->download('https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'song.mp3', format: 'mp3');  // its sound
```

The file is fetched by
[Suprsonic's video download API](https://suprsonic.ai/apis/video-download?utm_source=packagist&utm_medium=readme), so it does not matter
whether YouTube lets your server in. There is no yt-dlp, Python, FFmpeg, cookie or proxy to look after, so it also runs on shared
hosting. It needs PHP 8.1 or newer and nothing else.

## Install

```bash
composer require suprsonic/youtube-downloader
```

Put a key in your environment, or in Laravel's `.env`:

```
SUPRSONIC_API_KEY=omk_...
```

A key comes with 25 free credits, enough for 8 videos, and needs no card:
[get a key](https://suprsonic.ai/get-api-key?utm_source=packagist&utm_medium=readme).

## What works on a server

On 25 December 2026 we asked for eight public YouTube videos from GitHub's cloud machines, eight machines for each package, with the
line every guide shows (`getFirstCombinedFormat()`).
[The runs are public](https://github.com/founden-bot/youtube-downloader-php/actions/workflows/measure.yml):

| Package | Videos that arrived, of 64 | What it said otherwise |
|---|---|---|
| `athlon1600/youtube-downloader` 4.0.1, installed fresh | 0 | Fatal error: Declaration of ... must be compatible |
| The same with `php-curl-client` 1.2 | 0 | `VideoNotFoundException`, or `getPlayabilityStatusReason() on null` |
| `kclauhk/youtube-downloader` 4.3.13, its copy that is still kept up | 0 | Sign in to confirm you're not a bot |
| `suprsonic/youtube-downloader` | 64 | |

On a computer at home, yt-dlp is free and still gets most videos: use it there.

## Laravel

The class is ready to be asked for, with the key from your `.env`:

```php
use Suprsonic\YouTube\YouTubeDownloader;

Route::get('/video', function (Request $request, YouTubeDownloader $youtube) {
    $file = $youtube->getDownloadLinks($request->query('url'))->getFirstCombinedFormat();

    return redirect($file->url);
});
```

The key can also stand in `config/services.php`, as `'suprsonic' => ['key' => env('SUPRSONIC_API_KEY')]`. Use that if you cache your
configuration.

### Long videos: have the link sent to you

A few minutes of video take about 5 to 30 seconds, and an hour can take several minutes. That is too long for a web request. Name an
address of yours, and nothing waits:

```php
$job = $youtube->sendTo('https://your-app.com/hooks/video', $url, quality: '1080');
```

```php
use Suprsonic\YouTube\Webhook;

Route::post('/hooks/video', function (Request $request) {   // leave this address out of the CSRF check
    $sent = Webhook::read($request->getContent(), $request->headers->all(), config('services.suprsonic.webhook_secret'));
    if ($sent['type'] === 'video.download.done') {
        SaveVideo::dispatch($sent['data']['job_id'], $sent['data']['download_url']);
    }

    return response()->noContent();
});
```

`$youtube->getWebhookSecret()` gives you the secret once. `Webhook::read()` throws when the delivery is not ours. A server that does not
answer is tried again for up to 18 hours.

## What is the same

- `getDownloadLinks($video)` with a link or a YouTube id
- `getAllFormats()`, `getCombinedFormats()`, `getFirstCombinedFormat()`, `getAudioFormats()` and `getInfo()`
- On each format: `url`, `itag`, `mimeType`, `height`, `quality`, `qualityLabel`, `contentLength` and `getCleanMimeType()`
- `YouTubeStreamer`, which passes a file on to the visitor's browser with its ranges
- The exceptions: `YouTubeException`, `VideoNotFoundException` and `TooManyRequestsException`

## What is different

- **One MP4 with picture and sound, up to 1080p**, where YouTube only has them apart. A video smaller than the size you choose comes at
  the size it has. `getByHeight(1080)` chooses one, and `getVideoFormats()` (pictures without sound) is empty.
- **Choosing is free.** The file is made, and charged, when you first read its `url` or download it. The address works for an hour.
- `getPlaylistVideos($url)` lists a playlist, a channel or a TikTok account, up to 200 videos.
- **More sites:** public TikTok, Instagram, Facebook, X and Vimeo links work in the same calls.
- Cookies, proxies and user agents set on `getBrowser()` are accepted and not used. They are never sent on.
- Live streams and private videos are not in it. A video's captions are in
  [suprsonic/youtube-transcript](https://packagist.org/packages/suprsonic/youtube-transcript).

## What it costs

| | |
|---|---|
| A video, whatever its length (up to 12 hours and 2 GB) | 3 credits |
| Its sound only, as MP3 or M4A | 2 credits |
| Its title, channel, length and views | 1 credit |
| A playlist or channel, up to 200 videos with their titles | 1 credit |
| The same file again within an hour | nothing |
| A video that does not arrive | nothing |

500 credits are $9 once, valid for 12 months: about 166 videos. Monthly plans bring a video to about $0.03
([prices](https://suprsonic.ai/plans?utm_source=packagist&utm_medium=readme)). `$format->getCredits()` says what a file cost.

## Free where YouTube lets you in

If another library still gets some videos from your server, hand it over once. It is asked first, and what it gets is free. What YouTube
refuses comes through Suprsonic, from the same call:

```php
$youtube = new YouTubeDownloader(first: new \YouTube\YouTubeDownloader());   // of kclauhk/youtube-downloader
```

## When something goes wrong

Every error is a `YouTubeException`, so the `catch` you have still works once its `use` line is changed:

| | |
|---|---|
| `NoKeyException` | No key in `SUPRSONIC_API_KEY` |
| `VideoNotFoundException` | The site has no such video |
| `TooManyRequestsException` | Too many requests at once |
| `UnreachableException` | The API could not be reached, or the file not read to its end |
| `YouTubeException` | Anything else, with the reason in its message. Out of credits, `$paymentUrl` is where to buy more. |

`$e->errorCode` is a word your code can read, such as `video_private`:
[all of them](https://suprsonic.ai/apis/video-download?utm_source=packagist&utm_medium=readme#error-codes). Nothing is charged for an error.

## Good to know

- The video's address is sent to Suprsonic, with your key. Nothing else is.
- Download only what you have the right to. The sites' own terms apply to you.
- Do you run yt-dlp from PHP, for example with `norkunas/youtube-dl-php`? [A plugin for yt-dlp](https://github.com/founden-bot/yt-dlp-suprsonic)
  does the same there. The package exists for [Python](https://github.com/founden-bot/pytube-suprsonic),
  [Node](https://github.com/founden-bot/ytdl-core-suprsonic) and [Go](https://github.com/founden-bot/suprsonic-go) too.
- Not affiliated with athlon1600/youtube-downloader or YouTube. Made by
  [Suprsonic](https://suprsonic.ai/?utm_source=packagist&utm_medium=readme); questions to support@suprsonic.ai or the
  [issues](https://github.com/founden-bot/youtube-downloader-php/issues).

MIT license.

## Live Browser Tools, Agent Skills & Hugging Face Spaces

Try Suprsonic capabilities directly in your browser (25 free credits on signup, no card; failed calls cost $0; keyless x402 & Stripe MPP available from `$0.01-$0.18/call`):

- **Video & Audio:** [TikTok Downloader](https://suprsonic.ai/tiktok-video-downloader), [Facebook Downloader](https://suprsonic.ai/facebook-video-downloader), [Video Clipper](https://suprsonic.ai/video-clipper), [SRT/VTT Subtitle Generator](https://suprsonic.ai/subtitle-generator), [Video to Frames](https://suprsonic.ai/video-to-frames), [Audio Transcriber](https://suprsonic.ai/audio-transcriber), [Ad Breakdown](https://suprsonic.ai/ad-breakdown)
- **Web Data & Enrichment:** [Email Verifier](https://suprsonic.ai/email-verifier), [Work Email Finder](https://suprsonic.ai/email-finder), [Phone Validator](https://suprsonic.ai/phone-validator), [Google Maps Scraper](https://suprsonic.ai/google-maps-scraper), [Company Enrichment](https://suprsonic.ai/company-enrichment), [Website Screenshot](https://suprsonic.ai/website-screenshot)
- **Document AI & Media:** [Invoice OCR Parser](https://suprsonic.ai/invoice-parser), [Background Remover](https://suprsonic.ai/background-remover), [File Converter](https://suprsonic.ai/file-converter), [JSON Extractor](https://suprsonic.ai/json-extractor)
- **Ecosystem:** [14 Agent Skills](https://github.com/founden-bot/suprsonic-skills) | [20 Live Hugging Face Spaces](https://huggingface.co/suprsonic) | [n8n Verified Node & 9 Blueprints](https://github.com/founden-bot/n8n-suprsonic-workflows)

## Try Live (Zero Login), Hosted Video MCP & Pricing

- **Zero-login browser playground:** [suprsonic.ai/playground](https://suprsonic.ai/playground?utm_source=github&utm_medium=youtube-downloader-php)
- **Hosted Video MCP Server (Claude Code, Cursor, Codex, OpenAI Agents):** `https://suprsonic.ai/v1/mcp/video` (full 29-tool server: `https://suprsonic.ai/v1/mcp`)
- **9-Framework AI Agent Starter Cookbook:** [github.com/founden-bot/suprsonic-mcp-cookbook](https://github.com/founden-bot/suprsonic-mcp-cookbook)
- **Pricing ($0 on failed downloads):** 25 free credits on email confirmation (no card) at [suprsonic.ai/get-api-key](https://suprsonic.ai/get-api-key?utm_source=github&utm_medium=youtube-downloader-php), prepaid packs (valid for 12 months) from [$9 Starter Pack (500 credits)](https://suprsonic.ai/get-api-key?buy_pack=starter_500&utm_source=github&utm_medium=youtube-downloader-php), Pro $29/mo (7-day / 300-credit free trial) at [suprsonic.ai/plans](https://suprsonic.ai/plans), or [$290 Pro Annual Pass (24,000 credits)](https://suprsonic.ai/get-api-key?buy_pack=annual_pro_290&utm_source=github&utm_medium=youtube-downloader-php).

## Direct S3 / R2 Delivery, 50 Clips for 3 Credits & Prepaid Packs

- **Direct S3 / Cloudflare R2 / GCS upload (`upload_url`):** Pass any presigned PUT URL to `POST https://suprsonic.ai/v1/video/download` so finished MP4, MP3, or M4A files land straight in your bucket with zero server disk or egress.
- **Frame-accurate clipping (`start_seconds` / `end_seconds`):** Cut up to **50 clips from one video within 24 hours for 3 credits total** (first clip charges 3 credits for MP4 or 2 for audio; clips 2 to 50 of the same video, quality, and format cost 0 extra credits).
- **Hosted Video MCP (Claude, Codex, Cursor, ChatGPT):** `https://suprsonic.ai/v1/mcp/video` ([Setup](https://suprsonic.ai/mcp?utm_source=github&utm_medium=readme&utm_campaign=php-video)).
- **Pricing (25 free credits on signup, failed calls cost 0 credits):**
  - [Starter Pack ($9 once, 500 credits, valid 12 months)](https://suprsonic.ai/get-api-key?buy_pack=starter_500&utm_source=github&utm_medium=readme&utm_campaign=php-video): ~166 MP4s or 250 audio files
  - [Builder Pack ($25 once, 2,000 credits, valid 12 months)](https://suprsonic.ai/get-api-key?buy_pack=builder_2000&utm_source=github&utm_medium=readme&utm_campaign=php-video): ~666 MP4s or 1,000 audio files
  - [Pro Plan ($29/mo, 2,000 credits/mo, 7-day free trial)](https://suprsonic.ai/plans?plan=pro&utm_source=github&utm_medium=readme&utm_campaign=php-video)
