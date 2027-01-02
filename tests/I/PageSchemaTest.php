<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\SaveRepository;

#[RunTestsInSeparateProcesses]
final class PageSchemaTest extends TestCase {
    
    public function testUnavailableDocumentMatchesSchema(): void {
        Configuration::setRomPath('i', '/nonexistent/ff1-schema-test.nes');
        $document = $this->loadApi('data');
        self::assertSame(1, $document->getElementsByTagNameNS(GameData::XML_NAMESPACE, 'unavailable')->length);
        $this->validate($document);
    }
    
    public function testReferenceCatalogIgnoresLegacyViewAndEditorActions(): void {
        $this->requireRom();
        $document = $this->loadApi('data');
        self::assertNotNull($document->documentElement);
        self::assertFalse($document->documentElement->hasAttribute('view'));
        self::assertSame(64, $document->getElementsByTagNameNS(GameData::XML_NAMESPACE, 'spell')->length);
        $this->validate($document);
        
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['ff-action' => 'save'];
        $legacy = $this->loadApi('data?view=editor');
        self::assertSame($document->saveXML(), $legacy->saveXML());
    }
    
    public function testEditorErrorAndPreservedSaveMatchSchema(): void {
        $this->requireRom();
        $contents = str_repeat("\0", 8192);
        $contents[0x4FD] = "\xFF";
        $contents[0x4FE] = "\x55";
        $contents[0x4FF] = "\xAA";
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['ff-action' => 'download', 'ff-source' => base64_encode($contents), 'equipment' => []];
        $document = $this->loadApi('editor');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame(1.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:error)'));
        self::assertSame(4.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:editor/sf1:character)'));
        self::assertSame(32.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:editor/sf1:character/*/sf1:slot)'));
        self::assertSame(4.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:editor/sf1:character/sf1:stats[@hp="0"][@level="1"][@magic-defense="0"])'));
        self::assertSame(base64_encode($contents), $xpath->evaluate('string(/sf1:final-fantasy/sf1:editor/@source)'));
        $this->validate($document);
    }
    
    public function testEditorMetadataUsesDiskModificationTime(): void {
        $this->requireRom();
        $directory = ServerEnvironment::getDataDirectory() . '/slothsoft/final-fantasy/i/users';
        $repository = new SaveRepository($directory, Save::validate(...));
        $user = SaveRepository::userId('');
        $contents = str_repeat("\0", 8192);
        $contents[0x4FD] = "\xFF";
        $contents[0x4FE] = "\x55";
        $contents[0x4FF] = "\xAA";
        $repository->store($user, $contents);
        self::assertTrue(touch($directory . '/' . $user . '.sav', 946684800));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $document = $this->loadApi('editor?user=' . $user);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame('2000-01-01T00:00:00Z', $xpath->evaluate('string(/sf1:final-fantasy/sf1:editor/@modified)'));
        self::assertSame('8192', $xpath->evaluate('string(/sf1:final-fantasy/sf1:editor/@size)'));
        self::assertSame(946684800, $repository->getModifiedTime($user));
        $this->validate($document);
    }
    
    public function testEditorEndpointDownloadsSave(): void {
        $this->requireRom();
        ServerEnvironment::setDataDirectory(temp_dir('ff-download'));
        $contents = str_repeat("\0", 8192);
        $contents[0x4FD] = "\xFF";
        $contents[0x4FE] = "\x55";
        $contents[0x4FF] = "\xAA";
        $slots = array_fill(0, 4, ['id' => '0']);
        $equipment = array_fill(0, 4, ['weapons' => $slots, 'armor' => $slots]);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['ff-action' => 'download', 'ff-source' => base64_encode($contents), 'equipment' => $equipment];
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/api/editor');
        self::assertSame('/i/api/editor', (string) Module::resolveToAsset($url)->getUrlPath());
        $response = (new LookupAssetStrategy())->process(new ServerRequest('POST', $url));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('attachment;', $response->getHeaderLine('content-disposition'));
        self::assertSame($contents, (string) $response->getBody());
    }
    
    private function loadApi(string $path): DOMDocument {
        return Module::resolveToDOMWriter(FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/api/' . $path))->toDocument();
    }
    
    #[DataProvider('previews')]
    public function testPreviewDoesNotWriteSave(bool $stored, bool $valid): void {
        $this->requireRom();
        $path = Configuration::getRomPath('i');
        self::assertNotNull($path);
        $rom = GameData::fromFile($path);
        $contents = Save::newGame($rom);
        $directory = ServerEnvironment::getDataDirectory() . '/slothsoft/final-fantasy/i/users';
        $repository = new SaveRepository($directory, Save::validate(...));
        $user = SaveRepository::userId('');
        if ($stored) {
            $repository->store($user, $contents);
            self::assertTrue(touch($directory . '/' . $user . '.sav', 946684800));
        }
        $characters = (new Save($contents))->getCharacters();
        $weapons = array_filter($rom->getWeapons(), static fn(array $item): bool => in_array(0, $item['classes'], true));
        $weapon = reset($weapons);
        self::assertIsArray($weapon);
        $equipment = [];
        foreach ($characters as $index => $character) {
            foreach (['weapons', 'armor'] as $kind) {
                foreach ($character[$kind] as $slot => $item) {
                    $equipment[$index][$kind][$slot] = ['id' => (string) $item['id']];
                }
            }
        }
        $equipment[0]['weapons'][0] = ['id' => $valid
            ? (string) $weapon['id']
            : '41', 'equipped' => '1'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = ['user' => $user];
        $_POST = ['ff-action' => 'preview', 'equipment' => $equipment];
        $document = $this->loadApi('editor');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame($valid
            ? 0.0
            : 1.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:error)'));
        $stats = $characters[0]['stats'];
        self::assertSame((string) ($valid
            ? ($stats['damage'] + $weapon['damage']) & 255
            : $stats['damage']), $xpath->evaluate('string(//sf1:character[@index="0"]/sf1:stats/@damage)'));
        self::assertSame((string) ($valid
            ? ($stats['hit'] + $weapon['hit']) & 255
            : $stats['hit']), $xpath->evaluate('string(//sf1:character[@index="0"]/sf1:stats/@hit)'));
        self::assertSame($stored
            ? $contents
            : null, $repository->load($user));
        self::assertSame($stored
            ? 946684800
            : null, $repository->getModifiedTime($user));
        $this->validate($document);
    }
    
    /** @return list<array{bool,bool}> */
    public static function previews(): array {
        return [[true, true], [true, false], [false, true], [false, false]];
    }
    
    private function validate(DOMDocument $document): void {
        foreach ($document->getElementsByTagNameNS(GameData::XML_NAMESPACE, '*') as $element) {
            self::assertSame('sf1', $element->prefix);
        }
        self::assertTrue($document->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/i/1.0.xsd'));
    }
    
    private function requireRom(): void {
        $path = Configuration::getRomPath('i') ?? '';
        if (! is_file($path)) {
            self::markTestSkipped('Supply the original US ROM via FINAL_FANTASY_I_ROM for page integration tests.');
        }
    }
}

