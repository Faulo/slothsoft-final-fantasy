<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Exception;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\Configuration;

/** @runTestsInSeparateProcesses */
final class EnemySpriteTest extends TestCase {
    use UnpackHelper;
    
    /** @throws Exception */
    public function testEveryEnemyHasVisiblePixelsAndTransparency(): void {
        $path = Configuration::getRomPath('i');
        self::assertNotNull($path);
        $graphics = EnemyGraphics::fromFile($path);
        $dimensions = [];
        for ($enemy = 0; $enemy < 128; $enemy++) {
            $png = $graphics->getSprite($enemy);
            $info = getimagesizefromstring($png);
            self::assertIsArray($info, 'Enemy ' . $enemy);
            $dimensions[] = [$info[0], $info[1]];
            $chunks = self::chunks($png);
            self::assertSame("\0", $chunks['tRNS'][0]);
            $pixels = gzuncompress($chunks['IDAT']);
            self::assertIsString($pixels);
            self::assertNotSame('', trim($pixels, "\0"), 'Enemy ' . $enemy);
        }
        self::assertSame([[32, 32], [48, 48], [64, 64], [112, 96]], array_values(array_unique($dimensions, SORT_REGULAR)));
    }
    
    public function testReferenceSpritesResolveWithOriginalTilesAndPalettes(): void {
        foreach ([
                     0 => [32, 32, 'e60a68e55e2961d4d505950e4aefaba415b186d34d4f0f985949d79fc33a63d9'],
                     51 => [48, 48, '8bf037919c9a8e087774faad4606e5da60a03201350c1dd7e68e72acfef0a6bb'],
                     119 => [64, 64, 'b37f6a09bba3503f9c3ecd7b3f714c6b6b7a2483ba26735d20ba056101d8f32f'],
                     127 => [112, 96, '70eb19190fb2a279fe65dbff8af3df9b929f4460d0859a9be7d9629cd8bdb2f0']
                 ] as $enemy => [$width, $height, $hash]) {
            $path = '/i/gfx/enemy/' . $enemy;
            $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy' . $path);
            self::assertSame($path, (string) Module::resolveToAsset($url)->getUrlPath());
            $request = new ServerRequest('GET', $url);
            $response = (new LookupAssetStrategy())->process($request);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('image/png', explode(';', $response->getHeaderLine('Content-Type'))[0]);
            $png = (string) $response->getBody();
            $info = getimagesizefromstring($png);
            self::assertIsArray($info);
            self::assertSame([$width, $height, IMAGETYPE_PNG], array_slice($info, 0, 3));
            $chunks = self::chunks($png);
            $pixels = gzuncompress($chunks['IDAT']);
            self::assertIsString($pixels);
            self::assertSame($hash, hash('sha256', $chunks['PLTE'] . $pixels), 'Enemy ' . $enemy);
        }
    }
    
    public function testQueryUrlRemainsCompatibleAndPathIdTakesPrecedence(): void {
        $legacyUrl = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/enemy');
        $pathUrl = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/enemy/51');
        $legacy = (new LookupAssetStrategy())->process((new ServerRequest('GET', $legacyUrl))->withQueryParams(['enemy' => '51']));
        $path = (new LookupAssetStrategy())->process((new ServerRequest('GET', $pathUrl))->withQueryParams(['enemy' => '0']));
        self::assertSame(200, $legacy->getStatusCode());
        self::assertSame(200, $path->getStatusCode());
        self::assertSame((string) $legacy->getBody(), (string) $path->getBody());
    }
    
    public function testRejectsUnknownSpritePaths(): void {
        foreach (['-1', '128', '051', '51foo', '51/7'] as $segment) {
            $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/enemy/' . $segment);
            $response = (new LookupAssetStrategy())->process(new ServerRequest('GET', $url));
            self::assertSame(404, $response->getStatusCode(), $segment);
        }
    }
    
    public function testMissingRomDoesNotLeakItsPath(): void {
        Configuration::setRomPath('i', '/private/missing-game.nes');
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/enemy/51');
        self::assertSame('/i/gfx/enemy/51', (string) Module::resolveToAsset($url)->getUrlPath());
        $this->expectException(HttpStatusException::class);
        $this->expectExceptionCode(503);
        $this->expectExceptionMessage('Enemy graphics are currently unavailable.');
        Module::resolveToFileWriter($url);
    }
    
    /** @dataProvider invalidEnemies */
    public function testRejectsInvalidEnemy(string $enemy): void {
        $this->expectException(HttpStatusException::class);
        $this->expectExceptionCode(400);
        Module::resolveToFileWriter(FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/enemy?enemy=' . rawurlencode($enemy)));
    }
    
    /** @return list<array{string}> */
    public function invalidEnemies(): array {
        return [['-1'], ['128'], ['051'], ['51foo']];
    }
    
    /** @return array<string, string> */
    private static function chunks(string $png): array {
        $chunks = [];
        for ($offset = 8; $offset < strlen($png);) {
            $length = self::unpack('Nlength', substr($png, $offset, 4))['length'];
            $chunks[substr($png, $offset + 4, 4)] = substr($png, $offset + 8, $length);
            $offset += 12 + $length;
        }
        return $chunks;
    }
}
