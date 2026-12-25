<?php

declare(strict_types=1);

namespace Suprsonic\YouTube\Tests;

use PHPUnit\Framework\TestCase;
use Suprsonic\YouTube\Exception\NoKeyException;
use Suprsonic\YouTube\Exception\VideoNotFoundException;
use Suprsonic\YouTube\Exception\YouTubeException;
use Suprsonic\YouTube\Laravel\YouTubeDownloaderServiceProvider;
use Suprsonic\YouTube\Webhook;
use Suprsonic\YouTube\YouTubeDownloader;

final class YouTubeDownloaderTest extends TestCase
{
    private const FILM = 320000;
    private const VIDEO = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';

    /** @var resource */
    private static $server;
    private static string $root;
    private static string $asked;
    private string $folder;

    public static function setUpBeforeClass(): void
    {
        self::$asked = tempnam(sys_get_temp_dir(), 'asked');
        $port = random_int(20000, 60000);
        self::$root = "http://127.0.0.1:{$port}";
        self::$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/server.php'], [2 => ['file', '/dev/null', 'w']], $pipes, null, ['ASKED' => self::$asked, 'PATH' => (string) getenv('PATH')]);
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        unlink(self::$asked);
    }

    protected function setUp(): void
    {
        file_put_contents(self::$asked, '');
        $this->folder = sys_get_temp_dir() . '/youtube-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->folder}/*") ?: []);
        rmdir($this->folder);
    }

    private function youtube(?object $first = null): YouTubeDownloader
    {
        return new YouTubeDownloader('omk_test', $first, self::$root . '/v1');
    }

    /** @return list<array<string, mixed>> */
    private function asked(): array
    {
        return array_map(fn (string $line) => json_decode($line, true), file(self::$asked, FILE_IGNORE_NEW_LINES) ?: []);
    }

    public function testTheOtherLibrarysExampleRunsAsItStands(): void
    {
        $downloadOptions = $this->youtube()->getDownloadLinks(self::VIDEO);
        self::assertNotEmpty($downloadOptions->getAllFormats());
        self::assertSame([], $this->asked(), 'choosing is free');
        self::assertSame([720, 1080, 480, 360], array_map(fn ($one) => $one->height, $downloadOptions->getCombinedFormats()));
        self::assertStringNotContainsString('url', (string) json_encode($downloadOptions->getAllFormats()));
        self::assertSame([], $this->asked(), 'and so is listing');

        self::assertSame(self::$root . '/files/zoo.mp4', $downloadOptions->getFirstCombinedFormat()?->url);
        [$ask] = $this->asked();
        self::assertSame(['url' => self::VIDEO, 'format' => 'mp4', 'quality' => '720'], $ask['body']);
        self::assertSame(['Bearer omk_test', 'youtube-downloader-php/' . YouTubeDownloader::VERSION], [$ask['key'], $ask['agent']]);
        self::assertSame('video/mp4', $downloadOptions->getByHeight(1080)?->getCleanMimeType());
        self::assertCount(1, $this->asked(), 'one file, one ask');
    }

    public function testAVideoIsSavedUnderTheNameGivenOrItsOwn(): void
    {
        self::assertSame("{$this->folder}/film.mp4", $this->youtube()->download('aqz-KE-bpKQ', "{$this->folder}/film.mp4", '1080'));
        self::assertSame(self::FILM, filesize("{$this->folder}/film.mp4"));
        self::assertSame("{$this->folder}/Me_at_the_zoo.mp4", $this->youtube()->download(self::VIDEO, $this->folder));
        self::assertSame('1080', $this->asked()[0]['body']['quality']);
        $this->youtube()->download(self::VIDEO, "{$this->folder}/sound.mp3", format: 'mp3');
        self::assertSame(['url' => self::VIDEO, 'format' => 'mp3'], $this->asked()[4]['body']);
        self::assertSame([], glob("{$this->folder}/*.part"));
    }

    public function testABrokenConnectionGoesOnWhereItStopped(): void
    {
        $this->youtube()->download('https://www.tiktok.com/@a/video/breaks', "{$this->folder}/film.mp4");
        self::assertSame(str_repeat('0123456789abcdef', 20000), file_get_contents("{$this->folder}/film.mp4"));
        self::assertSame([null, 'bytes=100000-'], array_column(array_slice($this->asked(), 1), 'range'));
    }

    public function testALongVideoIsWaitedForByItsJob(): void
    {
        $file = $this->youtube()->getDownloadLinks('aLongVideo1')->getFirstCombinedFormat();
        self::assertSame(3, $file?->getCredits());
        self::assertSame(['job_id' => 'vdl_long'], $this->asked()[1]['body']);
    }

    public function testAVideoThatDoesNotComeSaysWhy(): void
    {
        try {
            $this->youtube()->download('goneVideo11', $this->folder);
            self::fail('nothing was said');
        } catch (YouTubeException $e) {
            self::assertInstanceOf(VideoNotFoundException::class, $e);
            self::assertSame(['video_not_found', false, 404], [$e->errorCode, $e->retriable, $e->getCode()]);
        }
        try {
            $this->youtube()->download('noCredits11', $this->folder);
            self::fail('nothing was said');
        } catch (YouTubeException $e) {
            self::assertSame('https://suprsonic.ai/plans?pack=9', $e->paymentUrl);
            self::assertStringContainsString($e->paymentUrl, $e->getMessage());
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->youtube()->getDownloadLinks('not a video');
    }

    public function testWithoutAKeyNothingIsAskedAndItSaysWhereToGetOne(): void
    {
        $this->expectException(NoKeyException::class);
        $this->expectExceptionMessage('https://suprsonic.ai/get-api-key');
        (new YouTubeDownloader('', null, self::$root . '/v1'))->download(self::VIDEO, $this->folder);
    }

    public function testWhatIsKnownOfAVideoAndAList(): void
    {
        $info = $this->youtube()->getDownloadLinks(self::VIDEO)->getInfo();
        self::assertSame(['Me at the zoo', 'jawed', 19, 452548881, '2005-04-24'], [$info->title, $info->channelTitle, $info->durationSeconds, $info->viewCount, $info->uploadDate?->format('Y-m-d')]);
        $videos = $this->youtube()->getPlaylistVideos('https://www.youtube.com/playlist?list=PL1', 900);
        self::assertSame(['jNQXAC9IVRw', 200], [$videos[0]->id, $this->asked()[1]['body']['max_videos']]);
    }

    public function testTheOtherLibraryIsAskedFirstAndItsFileIsUsedOnlyWhenItAnswers(): void
    {
        $theirs = fn (string $url) => new class($url) {
            public function __construct(private string $url)
            {
            }

            public function getDownloadLinks(string $video): object
            {
                return new class($this->url) {
                    public function __construct(private string $url)
                    {
                    }

                    /** @return list<object> */
                    public function getCombinedFormats(): array
                    {
                        return [(object) ['url' => $this->url, 'itag' => 18, 'height' => 360]];
                    }

                    public function getInfo(): object
                    {
                        return (object) ['title' => 'Theirs'];
                    }
                };
            }
        };
        $free = $this->youtube($theirs(self::$root . '/files/free.mp4'))->getDownloadLinks(self::VIDEO);
        self::assertSame([18, 0, 'Theirs'], [$free->getFirstCombinedFormat()?->itag, $free->getFirstCombinedFormat()?->getCredits(), $free->getInfo()->title]);
        $refused = $this->youtube($theirs('http://127.0.0.1:1/refused'))->getDownloadLinks(self::VIDEO);
        self::assertSame(self::$root . '/files/zoo.mp4', $refused->getFirstCombinedFormat()?->url);
    }

    public function testAServerIsToldWhenTheFileIsThere(): void
    {
        self::assertSame('vdl_hook', $this->youtube()->sendTo('https://app.test/hooks/video', self::VIDEO));
        self::assertSame('https://app.test/hooks/video', $this->asked()[0]['body']['webhook_url']);
        $secret = $this->youtube()->getWebhookSecret();
        $body = '{"type":"video.download.done","data":{"download_url":"https://files.test/a.mp4"}}';
        $signed = fn (int $at) => ['Webhook-Id' => 'evt_1', 'Webhook-Timestamp' => (string) $at,
            'webhook-signature' => ['v1,old v1,' . base64_encode(hash_hmac('sha256', "evt_1.{$at}.{$body}", 'a secret', true))]];
        self::assertSame('video.download.done', Webhook::read($body, $signed(time()), $secret)['type']);
        foreach ([[$body . ' ', $signed(time())], [$body, $signed(time() - 900)], [$body, []]] as [$said, $headers]) {
            try {
                Webhook::read($said, $headers, $secret);
                self::fail('a delivery nobody signed was read');
            } catch (\UnexpectedValueException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testLaravelGivesOneWithTheKeyOfItsSettings(): void
    {
        $app = new class extends \Illuminate\Container\Container {
        };
        $app->instance('config', new class {
            public function get(string $name): ?string
            {
                return $name === 'services.suprsonic.key' ? 'omk_settings' : null;
            }
        });
        (new YouTubeDownloaderServiceProvider($app))->register();
        self::assertSame($app->make(YouTubeDownloader::class), $app->make(YouTubeDownloader::class));
        $this->youtube()->getBrowser()->setCookieFile('./cookies.txt')->setUserAgent('Opera 7.6');
    }
}
