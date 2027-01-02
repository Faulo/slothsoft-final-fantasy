<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\Configuration;

#[RunTestsInSeparateProcesses]
final class EnemyGraphicsTest extends TestCase {
    public function testBothEditionsRenderEveryEnemy(): void {
        foreach (['NeoDemiforce', 'ChaosRush'] as $version) {
            $path = Configuration::getRomPath('ii', $version);
            self::assertNotNull($path);
            $graphics = EnemyGraphics::fromFile($path);
            for ($id = 0; $id < 128; $id++) {
                $image = getimagesizefromstring($graphics->getSprite($id));
                self::assertIsArray($image, "Enemy $id");
                self::assertSame(IMAGETYPE_PNG, $image[2]);
                self::assertContains($image[0], [32, 48, 96, 144]);
                self::assertContains($image[1], [32, 48, 96]);
            }
        }
    }
    
    public function testFinalBossSpriteResolvesThroughFarah(): void {
        $request = new ServerRequest('GET', 'farah://slothsoft@final-fantasy/ii/gfx/enemy');
        $request = $request->withQueryParams(['version' => 'ChaosRush', 'id' => '127']);
        $response = (new LookupAssetStrategy())->process($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', explode(';', $response->getHeaderLine('content-type'))[0]);
        $image = getimagesizefromstring((string) $response->getBody());
        self::assertIsArray($image);
        self::assertSame([144, 96, IMAGETYPE_PNG], array_slice($image, 0, 3));
    }
}
