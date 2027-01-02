<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use DOMDocument;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slothsoft\Core\FileSystem;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\I\GameData;
use Slothsoft\FinalFantasy\I\NesArchiveExtractor;

#[RunTestsInSeparateProcesses]
final class RomOutputCacheTest extends TestCase {
    private string $cacheDirectory;
    
    private string $originalCacheDirectory;
    
    protected function setUp(): void {
        $this->originalCacheDirectory = ServerEnvironment::getCacheDirectory();
        $this->cacheDirectory = sys_get_temp_dir() . '/ff-output-cache-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->cacheDirectory, 0700));
        ServerEnvironment::setCacheDirectory($this->cacheDirectory);
    }
    
    protected function tearDown(): void {
        ServerEnvironment::setCacheDirectory($this->originalCacheDirectory);
        FileSystem::removeDir($this->cacheDirectory);
    }
    
    /** @return iterable<string, array{list<array{string, array<string, string>, string}>}> */
    public static function cachedAssets(): iterable {
        yield 'Final Fantasy I' => [[
            ['/i/api/data', [], 'application/xml'],
            ['/i/gfx/map', ['map' => 'world'], 'image/png'],
            ['/i/gfx/enemy/51', [], 'image/png'],
            ['/i/font', [], 'font/ttf'],
        ]];
        $version = ['version' => 'ChaosRush'];
        yield 'Final Fantasy II' => [[
            ['/ii/api/data', $version, 'application/xml'],
            ['/ii/api/maps', $version + ['map' => '80'], 'application/xml'],
            ['/ii/gfx/map', $version + ['map' => '80'], 'image/png'],
            ['/ii/gfx/enemy', $version + ['id' => '0'], 'image/png'],
            ['/ii/gfx/menu', $version + ['id' => '0x6E', 'transparent' => '1'], 'image/png'],
            ['/ii/gfx/menu-tiles', $version, 'image/png'],
            ['/ii/gfx/item-icon-masks', $version, 'image/png'],
            ['/ii/font', $version, 'font/ttf'],
        ]];
    }
    
    /**
     * @param list<array{string, array<string, string>, string}> $assets
     */
    #[DataProvider('cachedAssets')]
    public function testWarmRequestsUseFinishedFilesAndKeepHttpValidators(array $assets): void {
        $cold = [];
        foreach ($assets as [$path, $query]) {
            $cold[] = $this->request($path, $query);
        }
        
        // With Savegame's cache unavailable, a builder that tries to regenerate will fail.
        $datasetDirectory = $this->cacheDirectory . '/slothsoft/savegame';
        self::assertDirectoryExists($datasetDirectory);
        FileSystem::removeDir($datasetDirectory);
        self::assertSame(0, file_put_contents($datasetDirectory, ''));
        
        foreach ($assets as $index => [$path, $query, $mime]) {
            $warm = $this->request($path, $query);
            self::assertSame(200, $cold[$index]->getStatusCode(), $path);
            self::assertSame(200, $warm->getStatusCode(), $path);
            self::assertSame($mime, explode(';', $warm->getHeaderLine('Content-Type'))[0], $path);
            self::assertSame((string) $cold[$index]->getBody(), (string) $warm->getBody(), $path);
            self::assertStringNotContainsString('unavailable', substr((string) $warm->getBody(), 0, 400), $path);
            self::assertSame($cold[$index]->getHeaderLine('Content-Disposition'), $warm->getHeaderLine('Content-Disposition'), $path);
            $etag = $cold[$index]->getHeaderLine('ETag');
            self::assertNotSame('', $etag, $path);
            self::assertSame($etag, $warm->getHeaderLine('ETag'), $path);
            $conditional = $this->request($path, $query, $etag);
            self::assertSame(304, $conditional->getStatusCode(), $path);
            self::assertSame('', (string) $conditional->getBody(), $path);
        }
    }
    
    public function testChangedOrMissingRomCannotHitEarlierOutput(): void {
        $path = $this->cacheDirectory . '/configured.nes';
        $rom = file_get_contents($this->getRomPath());
        self::assertIsString($rom);
        self::assertSame(strlen($rom), file_put_contents($path, $rom));
        Configuration::setRomPath('i', $path);
        
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/items');
        $initial = Module::resolveToFileWriter($url)->toFile();
        $catalog = $this->request('/i/api/data');
        self::assertSame(200, $catalog->getStatusCode());
        self::assertNotSame('', $catalog->getHeaderLine('ETag'));
        
        $header = substr($rom, 0, 16);
        $prg = NesArchiveExtractor::extractPrg($rom);
        $header[6] = chr(ord($header[6]) | 4);
        $withTrainer = $header . str_repeat("\xa5", 512) . $prg;
        if ($withTrainer === $rom) {
            $withTrainer[16] = "\0";
        }
        self::assertSame(strlen($withTrainer), file_put_contents($path, $withTrainer));
        Module::clearAllCachedAssets();
        $updated = Module::resolveToFileWriter($url)->toFile();
        self::assertNotSame((string) $initial, (string) $updated);
        self::assertSame(file_get_contents((string) $initial), file_get_contents((string) $updated));
        
        self::assertSame(3, file_put_contents($path, 'bad'));
        self::assertSame(503, $this->request('/i/gfx/items')->getStatusCode());
        self::assertTrue(unlink($path));
        self::assertSame(503, $this->request('/i/gfx/items')->getStatusCode());
        $unavailable = new DOMDocument();
        self::assertTrue($unavailable->loadXML((string) $this->request('/i/api/data')->getBody()));
        self::assertSame(1, $unavailable->getElementsByTagNameNS(GameData::XML_NAMESPACE, 'unavailable')->length);
    }
    
    public function testFailedGenerationAndEvictionCanBeRetried(): void {
        $cache = new RomOutputCache('i', $this->getRomPath());
        $generate = static fn(): string => 'finished';
        try {
            $cache->get('test.png', static fn(): string => throw new RuntimeException('Generation failed.'));
            self::fail('Generation should have failed.');
        } catch (RuntimeException $exception) {
            self::assertSame('Generation failed.', $exception->getMessage());
        }
        $file = $cache->get('test.png', $generate);
        self::assertSame('finished', $file->toString());
        self::assertTrue(unlink($file->getPathname()));
        $regenerated = $cache->get('test.png', $generate);
        self::assertSame('finished', $regenerated->toString());
        self::assertSame($file->getPathname(), $regenerated->getPathname());
    }
    
    public function testConcurrentMissesPublishOneCompleteFile(): void {
        $worker = <<<'PHP'
            require $argv[1];
            [$directory, $romPath] = array_slice($argv, 2);
            \Slothsoft\Core\ServerEnvironment::setCacheDirectory($directory);
            $cache = new \Slothsoft\FinalFantasy\RomOutputCache('i', $romPath);
            $file = $cache->get('test.png', static function () use ($directory): string {
                file_put_contents($directory . '/generation-count', '1', FILE_APPEND | LOCK_EX);
                usleep(300000);
                return 'complete';
            });
            echo $file->toString();
            PHP;
        $command = [PHP_BINARY, '-r', $worker, '--', dirname(__DIR__) . '/vendor/autoload.php', $this->cacheDirectory, $this->getRomPath()];
        $processes = [];
        try {
            foreach ([0, 1] as $index) {
                $output = $this->cacheDirectory . '/worker-' . $index;
                $process = proc_open($command, [1 => ['file', $output, 'w'], 2 => ['file', $output . '.err', 'w']], $pipes);
                if ($process === false) {
                    self::fail('Could not start the cache worker.');
                }
                $processes[$output] = $process;
            }
            foreach ($processes as $output => $process) {
                $exitCode = proc_close($process);
                unset($processes[$output]);
                self::assertSame(0, $exitCode, (string) file_get_contents($output . '.err'));
                self::assertSame('complete', file_get_contents($output));
            }
            self::assertSame('1', file_get_contents($this->cacheDirectory . '/generation-count'));
        } finally {
            foreach ($processes as $process) {
                proc_close($process);
            }
        }
    }
    
    /** @param array<string, string> $query */
    private function request(string $path, array $query = [], string $etag = ''): ResponseInterface {
        Module::clearAllCachedAssets();
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy' . $path);
        $request = (new ServerRequest('GET', $url))->withQueryParams($query);
        if ($etag !== '') {
            $request = $request->withHeader('If-None-Match', $etag);
        }
        $response = (new LookupAssetStrategy())->process($request);
        $body = $response->getBody();
        try {
            return $response->withBody(Utils::streamFor((string) $body));
        } finally {
            $body->close();
        }
    }
    
    private function getRomPath(): string {
        $path = Configuration::getRomPath('i');
        self::assertNotNull($path);
        return $path;
    }
}
