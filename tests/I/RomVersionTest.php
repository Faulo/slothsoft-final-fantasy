<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\SaveRepository;
use Slothsoft\FinalFantasy\UnpackHelper;

#[RunTestsInSeparateProcesses]
final class RomVersionTest extends TestCase {
    use UnpackHelper;
    
    public function testAliasesSelectCatalogAndAssetDataInTheSameProcess(): void {
        $original = Configuration::getRomPath('i');
        self::assertNotNull($original);
        $rom = file_get_contents($original);
        self::assertIsString($rom);
        $header = 16 + ((ord($rom[6]) & 4) !== 0
                ? 512
                : 0);
        $rom[$header + 0x30000 + 14 * 8 + 1] = chr(17); // Falchon's damage.
        $glyph = $header + 0x24800 + 10 * 16; // Capital A in the menu font.
        $row = chr((ord($rom[$glyph]) & ord($rom[$glyph + 8])) ^ 0xFF);
        $rom[$glyph] = $rom[$glyph + 8] = $row;
        $variant = temp_file(__CLASS__);
        self::assertSame(strlen($rom), file_put_contents($variant, $rom));
        Configuration::setRomPath('i', $original, 'US');
        Configuration::setRomPath('i', $variant, 'Test Copy');
        Configuration::setRomPath('i', $variant, 'Another alias');
        
        foreach (['US' => 15, 'Test Copy' => 17, 'Another alias' => 17] as $alias => $damage) {
            $document = new DOMDocument();
            $response = $this->request('api/data', ['version' => $alias]);
            self::assertSame(200, $response->getStatusCode());
            self::assertTrue($document->loadXML((string) $response->getBody()));
            self::assertTrue($document->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/i/1.0.xsd'));
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
            self::assertSame($alias, $xpath->evaluate('string(/*/@rom-version)'));
            self::assertSame((string) $damage, $xpath->evaluate('string(//sf1:weapon[@id="15"]/@damage)'));
            self::assertSame($alias === 'US'
                ? GameData::US_PRG_SHA256
                : hash('sha256', substr($rom, $header)),
                $xpath->evaluate('string(/*/@rom-sha256)'));
        }
        
        $originalFont = (string) $this->request('font', ['version' => 'US'])->getBody();
        $variantFont = (string) $this->request('font', ['version' => 'Test Copy'])->getBody();
        $anotherFont = (string) $this->request('font', ['version' => 'Another alias'])->getBody();
        self::assertStringStartsWith("\0\1\0\0", $variantFont);
        self::assertNotSame(self::readFontTable($originalFont, 'glyf'), self::readFontTable($variantFont, 'glyf'));
        self::assertSame(self::readFontTable($variantFont, 'glyf'), self::readFontTable($anotherFont, 'glyf'));
        self::assertSame('Final Fantasy I US', self::readFontNames($originalFont)[1]);
        self::assertSame('Final Fantasy I Test Copy', self::readFontNames($variantFont)[1]);
        self::assertSame('Final Fantasy I Another alias', self::readFontNames($anotherFont)[1]);
        self::assertSame('Final Fantasy I', self::readFontNames((string) $this->request('font')->getBody())[1]);
        foreach (['gfx/items', 'gfx/cursor', 'gfx/class/0', 'gfx/enemy/0', 'gfx/map'] as $asset) {
            $response = $this->request($asset, ['version' => 'Test Copy', 'map' => '0']);
            self::assertSame(200, $response->getStatusCode(), $asset);
            self::assertStringStartsWith("\x89PNG", (string) $response->getBody(), $asset);
            self::assertSame(503, $this->request($asset, ['version' => 'Unknown', 'map' => '0'])->getStatusCode(), $asset);
        }
        $css = (string) $this->request('css/default')->getBody();
        self::assertStringContainsString('font-family: "Final Fantasy I Test Copy";', $css);
        self::assertStringContainsString('i/font?version=Test%20Copy', $css);
        self::assertStringContainsString('i/gfx/items?version=Test%20Copy', $css);
        self::assertStringContainsString('i/gfx/cursor?version=Test%20Copy', $css);
        
        Configuration::setDefaultRomVersion('Test Copy', 'i');
        self::assertSame($variantFont, (string) $this->request('font')->getBody());
        self::assertSame('NeoDemiforce', Configuration::getDefaultRomVersion());
    }
    
    public function testNamedSavesAreSeparateAndTheDefaultKeepsExistingSaves(): void {
        $rom = Configuration::getRomPath('i');
        self::assertNotNull($rom);
        Configuration::setRomPath('i', $rom, 'US');
        Configuration::setRomPath('i', $rom, 'Copy');
        Configuration::setDefaultRomVersion('US', 'i');
        ServerEnvironment::setDataDirectory(temp_dir(__CLASS__));
        $directory = ServerEnvironment::getDataDirectory() . '/slothsoft/final-fantasy/i';
        $legacy = new SaveRepository($directory . '/users', Save::validate(...));
        $user = SaveRepository::userId('');
        $contents = Save::newGame(GameData::fromFile($rom));
        $contents[0x1FFF] = "\x5A";
        $legacy->store($user, $contents);
        
        $this->assertEditorSource(['user' => $user], $contents);
        $this->assertEditorSource(['user' => $user, 'version' => 'US'], $contents);
        $copy = ['user' => $user, 'version' => 'Copy'];
        $originalCopy = Save::newGame(GameData::fromFile($rom));
        $this->assertEditorSource($copy, $originalCopy);
        
        $slots = array_fill(0, 4, ['id' => '0']);
        $equipment = array_fill(0, 4, ['weapons' => $slots, 'armor' => $slots]);
        $equipment[0]['weapons'][0]['id'] = '1';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['ff-action' => 'save', 'equipment' => $equipment];
        Module::clearAllCachedAssets();
        self::assertSame(200, $this->request('api/editor', $copy, 'POST')->getStatusCode());
        $named = new SaveRepository($directory . '/versions/' . hash('sha256', 'Copy') . '/users', Save::validate(...));
        $edited = $named->load($user);
        self::assertNotNull($edited);
        self::assertSame(1, (new Save($edited))->getCharacters()[0]['weapons'][0]['id']);
        self::assertSame($contents, $legacy->load($user));
    }
    
    /** @param array<string, string> $query */
    private function assertEditorSource(array $query, string $contents): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $document = new DOMDocument();
        self::assertTrue($document->loadXML((string) $this->request('api/editor', $query)->getBody()));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame(base64_encode($contents), $xpath->evaluate('string(/*/sf1:editor/@source)'));
    }
    
    /** @param array<string, string> $query */
    private function request(string $asset, array $query = [], string $method = 'GET'): ResponseInterface {
        $request = new ServerRequest($method, 'farah://slothsoft@final-fantasy/i/' . $asset);
        return (new LookupAssetStrategy())->process($request->withQueryParams($query));
    }
}
