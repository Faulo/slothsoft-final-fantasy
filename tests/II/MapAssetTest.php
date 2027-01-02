<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMXPath;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\UnpackHelper;

#[RunTestsInSeparateProcesses]
final class MapAssetTest extends TestCase {
    use UnpackHelper;
    
    public function testBothRomAliasesResolveMapDataAndGraphics(): void {
        foreach (['ChaosRush', 'NeoDemiforce'] as $version) {
            $reference = FarahUrl::createFromReference("farah://slothsoft@final-fantasy/ii/api/maps?version=$version&map=80");
            $document = Module::resolveToDOMWriter($reference)->toDocument();
            self::assertTrue($document->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/ii/1.0.xsd'));
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('sf2', Catalog::XML_NAMESPACE);
            self::assertSame($version, $xpath->evaluate('string(/*/@rom-version)'));
            self::assertSame('80', $xpath->evaluate('string(/*/@selected)'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:map[@id="world"]/sf2:connection)'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:map[@id="80"]/sf2:chest[@item-id="122"][@x="29"][@y="18"])'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:map[@id="80"]/sf2:connection)'));
            foreach (['world' => 4096, '80' => 512] as $map => $side) {
                $parameters = ['version' => $version, 'map' => (string) $map];
                $url = 'farah://slothsoft@final-fantasy/ii/gfx/map?' . http_build_query($parameters);
                $response = (new LookupAssetStrategy())->process((new ServerRequest('GET', $url))->withQueryParams($parameters));
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('image/png', explode(';', $response->getHeaderLine('content-type'))[0]);
                $png = (string) $response->getBody();
                self::assertStringStartsWith("\x89PNG\r\n\x1A\n", $png);
                self::assertSame(['width' => $side, 'height' => $side], self::unpack('Nwidth/Nheight', substr($png, 16, 8)));
            }
        }
    }
}
