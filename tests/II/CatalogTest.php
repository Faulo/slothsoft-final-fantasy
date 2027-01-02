<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMElement;
use DOMException;
use DOMXPath;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\UnpackHelper;
use Slothsoft\FinalFantasy\XmlElements;

#[RunTestsInSeparateProcesses]
final class CatalogTest extends TestCase {
    use UnpackHelper;
    
    public function testDefaultAliasParticipatesInArgumentAndExecutableCaching(): void {
        $asset = Module::resolveToAsset(FarahUrl::createFromReference('farah://slothsoft@final-fantasy/ii/api/data'));
        $explicit = FarahUrlArguments::createFromValueList(['version' => 'NeoDemiforce']);
        $original = $asset->bindArguments();
        self::assertSame($original, $asset->bindArguments($explicit));
        $catalog = $asset->lookupExecutable();
        self::assertSame($catalog, $asset->lookupExecutable($explicit));
        
        Configuration::setDefaultRomVersion('ChaosRush');
        self::assertNotSame($original, $asset->bindArguments());
        self::assertNotSame($catalog, $asset->lookupExecutable());
        self::assertSame('ChaosRush', $asset->lookupExecutable()->getUrlArguments()->get('version'));
        self::assertSame($catalog, $asset->lookupExecutable($explicit));
    }
    
    public function testBothEditionsResolveInOneProcess(): void {
        foreach ([
                     'NeoDemiforce' => ['BOLT', 'Mithril'],
                     'ChaosRush' => ["T\u{E0E6}\u{E0E7}\u{E0E8}", 'Mythril'],
                 ] as $version => [$spell, $shield]) {
            $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/ii/api/data?version=' . $version);
            self::assertSame('/ii/api/data', (string) Module::resolveToAsset($url)->getUrlPath());
            $document = Module::resolveToDOMWriter($url)->toDocument();
            self::assertTrue($document->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/ii/1.0.xsd'));
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('sf2', Catalog::XML_NAMESPACE);
            self::assertSame($version, $xpath->evaluate('string(/*/@rom-version)'));
            self::assertSame($spell, $xpath->evaluate('string(//sf2:spell[@id="2"]/@name)'));
            self::assertSame('LegEater', $xpath->evaluate('string(//sf2:enemy[@id="0"]/@name)'));
            self::assertSame("\u{E06F}" . $shield, $xpath->evaluate('string(//sf2:shield[@id="51"]/@name)'));
            self::assertSame("\u{E070}", $xpath->evaluate('substring(//sf2:weapon[@id="59"]/@name, 1, 1)'));
            self::assertSame('knife', $xpath->evaluate('string(//sf2:weapon[@id="59"]/@kind)'));
            $diamond = '//sf2:piece[@kind="body"][substring(@name, 2)="Diamond"]';
            $diamondPieces = $xpath->query($diamond);
            self::assertNotFalse($diamondPieces);
            self::assertSame(2, $diamondPieces->length);
            self::assertSame("\u{E0CA}Diamond", $xpath->evaluate('string(' . $diamond . '[@defense="43"][@evasion-penalty="47"]/@name)'));
            self::assertSame($version === 'ChaosRush'
                ? "\u{E0D0}Diamond"
                : "\u{E0CA}Diamond", $xpath->evaluate('string(' . $diamond . '[@defense="43"][@evasion-penalty="5"]/@name)'));
            $clothes = $version === 'ChaosRush'
                ? "\u{E0CA}Clothes"
                : 'Clothes';
            $ribbon = $version === 'ChaosRush'
                ? "\u{E0CB}Ribbon"
                : 'Ribbon';
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:piece[@kind="body"][@name="' . $clothes . '"][@price="10"][@defense="1"][@evasion-penalty="5"][@spell-penalty="2"][@magic-defense="5"][@magic-evasion-bonus="0"][@resist-mask="0"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:piece[@kind="head"][@name="' . $ribbon . '"][@defense="10"][@magic-evasion-bonus="21"][@resist-mask="255"])'));
            self::assertSame(1.0, $xpath->evaluate("count(//sf2:piece[@kind='head'][@name='\u{E0CB}Leather'][@defense='1'][@evasion-penalty='2'])"));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:piece[@id="120"][@evasion-penalty="2"][@spell-penalty="0"][@bonus-stat="agility"][@bonus-amount="10"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:piece[@id="122"][@buy-price="20"]/sf2:source[@kind="treasure"][@map-id="80"][@x="29"][@y="18"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:piece[@id="122"]/sf2:source[@kind="starting-equipment"][@id="1"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:weapon[@id="86"][@on-hit="permanent-status"][@inflicts="curse"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:weapon[@id="89"][@on-hit="drain-hp"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:weapon[@id="82"][@cast-magic-id="38"][@cast-level="8"][@break-threshold="100"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:spell[@id="1"][@tome-id="152"][@price="100"][@buy-price="400"][@cast-level="8"][@element-mask="2"])'));
            self::assertSame(31.0, $xpath->evaluate('count(//sf2:item[@kind="consumable"])'));
            self::assertSame(14.0, $xpath->evaluate('count(//sf2:item[@kind="key"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:item[@id="14"][@cast-magic-id="54"][@cast-level="7"][not(@price)])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:item[@id="27"][@field-use="rest-outdoors"][not(@cast-magic-id)])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:item[@id="28"][@cast-level="13"][@cast-target="all-enemies"][@cast-accuracy="95"][@cast-base-accuracy="50"][@cast-bonus-family-mask="1"][@break-threshold="20"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:enemy[@id="0"][@family-mask="4"][@attack="4"][@accuracy="60"][@base-fear="10"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:ability[@id="90"][@level="4"][@accuracy="70"][@inflicts="sleep"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:item[@id="1"]/sf2:use[@kind="minimap"])'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:item[@id="1"]/sf2:source[@kind="scripted"][@label="Scott"][@map-id="35"])'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:item[@id="10"]/sf2:source[@kind="scripted"][@requires-item="9"])'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:item[@id="8"]/sf2:use[@kind="npc"][@label="Dreadnought core"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:item[@id="28"][@cast-effect-min="260"][@cast-effect-max="1040"][@cast-effect-unit="hp-damage"])'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:ability[@effect-kind="self-destruct"][@effect-condition="below-max-hp"])'));
            self::assertSame(0.0, $xpath->evaluate('count(//@*[local-name() = "icon" or starts-with(local-name(), "icon-")])'));
            self::assertSame('6', $xpath->evaluate('string(//sf2:enemy[@id="0"]/@hp)'));
            self::assertSame('7', $xpath->evaluate('string(//sf2:weapon[@id="59"]/@attack)'));
            self::assertSame(9.0, $xpath->evaluate('count(//sf2:shield)'));
            self::assertSame(40.0, $xpath->evaluate('count(//sf2:piece)'));
            self::assertSame(20.0, $xpath->evaluate('count(//sf2:spell[@school="white"])'));
            self::assertSame(128.0, $xpath->evaluate('count(//sf2:enemy)'));
            self::assertGreaterThan(0, $xpath->evaluate('count(//sf2:enemy/sf2:ability-ref)'));
            self::assertSame(0.0, $xpath->evaluate('count(//sf2:enemy[not(sf2:drop)] | //sf2:enemy[sum(sf2:drop/@rolls) != 100])'));
            self::assertSame($xpath->evaluate('count(//sf2:source[@kind="drop"])'), $xpath->evaluate('count(//sf2:enemy/sf2:drop[@kind="item"][@name])'));
            $vampThorn = '//sf2:enemy[@id="1"][@drop-set="27"][@average-drop-value="18.17"]';
            self::assertSame(['gil:3:39', 'gil:6:30', 'gil:12:10', 'item:17:10', 'item:22:5', 'item:16:6'], array_map(
                static fn(DOMElement $drop): string => $drop->getAttribute('kind') . ':' . ($drop->getAttribute('gil') . $drop->getAttribute('item-id')) . ':' . $drop->getAttribute('rolls'),
                XmlElements::query($xpath, $vampThorn . '/sf2:drop')));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:item[@id="16"][@name = ' . $vampThorn . '/sf2:drop[@item-id="16"]/@name]/sf2:source[@kind="drop"][@id="1"][@rolls="6"])'));
            self::assertSame(1.0, $xpath->evaluate('count(//sf2:enemy[@id="127"]/sf2:drop[@kind="none"][@rolls="100"][not(@item-id)])'));
            self::assertSame(0.0, $xpath->evaluate('count(//*[@name and contains(@name, "�")])'));
            $nameAttributes = $xpath->query('//@name');
            self::assertNotFalse($nameAttributes);
            $characters = [];
            foreach ($nameAttributes as $attribute) {
                foreach (mb_str_split((string) $attribute->nodeValue, encoding: 'UTF-8') as $character) {
                    $characters[mb_ord($character, 'UTF-8')] = $character;
                }
            }
            self::assertSame([], array_diff_key($characters, TextCodec::fontCharacterMap()), $version);
        }
    }
    
    public function testVersionedFontsResolve(): void {
        $fonts = [];
        foreach (['NeoDemiforce', 'ChaosRush'] as $version) {
            $url = 'farah://slothsoft@final-fantasy/ii/font?version=' . $version;
            $request = (new ServerRequest('GET', $url))->withQueryParams(['version' => $version]);
            $response = (new LookupAssetStrategy())->process($request);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('font/ttf', explode(';', $response->getHeaderLine('content-type'))[0]);
            $font = (string) $response->getBody();
            self::assertStringStartsWith("\x00\x01\x00\x00", $font);
            $tableCount = self::unpack('n', substr($font, 4, 2))[1];
            $directory = substr($font, 12, 16 * $tableCount);
            $cpal = strpos($directory, 'CPAL');
            self::assertNotFalse($cpal);
            $paletteTable = self::unpack('Noffset/Nlength', substr($directory, $cpal + 8, 8));
            $palette = substr($font, $paletteTable['offset'], $paletteTable['length']);
            self::assertSame(1, self::unpack('n', substr($palette, 2, 2))[1]);
            self::assertSame("\0\0\0\x80", substr($palette, 14));
            $colr = strpos($directory, 'COLR');
            self::assertNotFalse($colr);
            $colorTable = self::unpack('Noffset/Nlength', substr($directory, $colr + 8, 8));
            $layers = substr($font, $colorTable['offset'], $colorTable['length']);
            $header = self::unpack('nversion/nbases/NbaseOffset/NlayerOffset/nlayers', $layers);
            $palettes = [0xCA => [], 0x8A => []];
            for ($index = 0; $index < $header['bases']; $index++) {
                $base = self::unpack('nglyph/nfirst/ncount', substr($layers, $header['baseOffset'] + $index * 6, 6));
                $tile = $base['glyph'] + 0x6E - 1;
                if (! isset($palettes[$tile])) {
                    continue;
                }
                for ($layer = $base['first']; $layer < $base['first'] + $base['count']; $layer++) {
                    $component = self::unpack('nglyph/npalette', substr($layers, $header['layerOffset'] + $layer * 4, 4));
                    self::assertGreaterThan(146, $component['glyph']);
                    $palettes[$tile][] = $component['palette'];
                }
            }
            self::assertSame([0xFFFF, 0], $palettes[0xCA]);
            self::assertSame([], $palettes[0x8A]);
            $characters = TextCodec::fontCharacterMap();
            self::assertSame(0xBE, $characters[ord('"')]);
            foreach ([ord('A') => 0x8A, 0x2026 => 0xC3, 0x1D0D => 0xC7, 0x029C => 0xC8, 0x1D18 => 0xC9] as $character => $tile) {
                self::assertSame($tile, $characters[$character]);
            }
            foreach ($characters as $code => $tile) {
                self::assertStringContainsString(pack('N3', $code, $code, $tile - 0x6E + 1), $font);
            }
            $fonts[] = $font;
        }
        self::assertNotSame($fonts[0], $fonts[1]);
    }
    
    public function testDecodesPrivateGlyphsAlongsideTextAndCompoundTiles(): void {
        $codec = new TextCodec("\0\xAC" . str_repeat("\0", 49), "\0\xB1" . str_repeat("\0", 49));
        self::assertSame("A\u{E06E}in\u{E07C}s\u{E0F7}", $codec->decode("\x8A\x6E\x3C\x7C\xB6\xF7"));
        self::assertSame("A\u{E07B}\u{E0DE}\u{E0D0}", $codec->decode("\x8A\x7B\xDE\xD0"));
        self::assertSame(0xF7, TextCodec::fontCharacterMap()[0xE0F7]);
        self::assertArrayNotHasKey(0xE08A, TextCodec::privateFontCharacterMap());
    }
    
    public function testEquipmentMaskSheetsResolveWithRomPixels(): void {
        foreach (['NeoDemiforce', 'ChaosRush'] as $version) {
            $url = 'farah://slothsoft@final-fantasy/ii/gfx/item-icon-masks?version=' . $version;
            $response = (new LookupAssetStrategy())->process((new ServerRequest('GET', $url))->withQueryParams(['version' => $version]));
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('image/png', explode(';', $response->getHeaderLine('content-type'))[0]);
            $png = (string) $response->getBody();
            $chaos = $version === 'ChaosRush';
            self::assertSame(['width' => 24, 'height' => $chaos
                ? 96
                : 88], self::unpack('Nwidth/Nheight', substr($png, 16, 8)));
            $pixels = self::pngScanlines($png);
            $armorFirstRow = substr($pixels, 7 * 8 * 25 + 1, 24);
            self::assertSame($chaos
                ? [2, 2, 4]
                : [0, 0, 0], [
                substr_count(substr($armorFirstRow, 0, 8), "\1"),
                substr_count(substr($armorFirstRow, 8, 8), "\1"),
                substr_count(substr($armorFirstRow, 16, 8), "\1"),
            ]);
        }
    }
    
    public function testMissingEditionStillReturnsValidCatalogDocument(): void {
        Configuration::setRomPath('ii', null, 'ChaosRush');
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/ii/api/data?version=ChaosRush');
        $document = Module::resolveToDOMWriter($url)->toDocument();
        self::assertTrue($document->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/ii/1.0.xsd'));
        self::assertSame(1, $document->getElementsByTagNameNS(Catalog::XML_NAMESPACE, 'unavailable')->length);
    }
    
    public function testIndividualMenuPngsMatchTheFullSheet(): void {
        $armors = [];
        foreach (['NeoDemiforce', 'ChaosRush'] as $version) {
            $base = 'farah://slothsoft@final-fantasy/ii/gfx/';
            $lookup = new LookupAssetStrategy();
            $sheetResponse = $lookup->process((new ServerRequest('GET', $base . 'menu-tiles'))->withQueryParams(['version' => $version]));
            self::assertSame(200, $sheetResponse->getStatusCode());
            $sheet = (string) $sheetResponse->getBody();
            self::assertSame(['width' => 584, 'height' => 16], self::unpack('Nwidth/Nheight', substr($sheet, 16, 8)));
            $sheetPixels = self::pngScanlines($sheet);
            $armor = null;
            foreach ([['0x6E', 0x6E], ['111', 0x6F], ['0x8A', 0x8A], ['138', 0x8A], ['202', 0xCA], ['0xD0', 0xD0], ['255', 0xFF]] as [$query, $id]) {
                $response = $lookup->process((new ServerRequest('GET', $base . 'menu'))->withQueryParams(['version' => $version, 'id' => $query]));
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('image/png', explode(';', $response->getHeaderLine('content-type'))[0]);
                $tile = (string) $response->getBody();
                self::assertSame(['width' => 8, 'height' => 8], self::unpack('Nwidth/Nheight', substr($tile, 16, 8)));
                self::assertStringNotContainsString('tRNS', $tile);
                $expected = '';
                $row = intdiv($id - 0x6E, 73) * 8;
                $column = (($id - 0x6E) % 73) * 8;
                for ($y = 0; $y < 8; $y++) {
                    $expected .= "\0" . substr($sheetPixels, ($row + $y) * 585 + 1 + $column, 8);
                }
                self::assertSame($expected, self::pngScanlines($tile), "$version tile $id");
                if ($id === 0xCA) {
                    $armor = $tile;
                }
            }
            self::assertNotNull($armor);
            $armors[] = $armor;
            $response = $lookup->process((new ServerRequest('GET', $base . 'menu'))->withQueryParams(['version' => $version, 'id' => '0xCA', 'transparent' => '1']));
            self::assertSame(200, $response->getStatusCode());
            $transparent = (string) $response->getBody();
            self::assertStringContainsString("tRNS\xFF\xFF\0\xFF", $transparent);
            self::assertSame(self::pngScanlines($armor), self::pngScanlines($transparent));
        }
        self::assertCount(2, array_unique($armors));
    }
    
    public function testRejectsMenuGlyphOutsideTheTileBlock(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/ii/gfx/menu?id=0x6D');
        $this->expectException(HttpStatusException::class);
        $this->expectExceptionCode(400);
        Module::resolveToFileWriter($url);
    }
    
    private static function pngScanlines(string $png): string {
        $data = strpos($png, 'IDAT');
        self::assertNotFalse($data);
        $length = self::unpack('N', substr($png, $data - 4, 4))[1];
        $pixels = gzuncompress(substr($png, $data + 4, $length));
        self::assertNotFalse($pixels);
        return $pixels;
    }
    
    /** @throws DOMException */
    public function testTwoAliasesCanUseTheSameRomAndOneCanBeTheDefault(): void {
        $path = Configuration::getRomPath('ii', 'NeoDemiforce');
        self::assertNotNull($path);
        Configuration::setRomPath('ii', $path, 'Demiforce');
        Configuration::setDefaultRomVersion('Demiforce');
        $base = 'farah://slothsoft@final-fantasy/ii/';
        $url = FarahUrl::createFromReference($base . 'api/data');
        $catalog = Module::resolveToDOMWriter($url)->toDocument();
        self::assertTrue($catalog->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/ii/1.0.xsd'));
        $root = $catalog->documentElement;
        self::assertInstanceOf(DOMElement::class, $root);
        self::assertSame('Demiforce', $root->getAttribute('rom-version'));
        $original = Module::resolveToDOMWriter(FarahUrl::createFromReference($base . 'api/data?version=NeoDemiforce'))->toDocument();
        $root->setAttribute('rom-version', 'NeoDemiforce');
        self::assertSame($original->saveXML(), $catalog->saveXML());
        $lookup = new LookupAssetStrategy();
        $request = new ServerRequest('GET', $base . 'font');
        $aliasFont = (string) $lookup->process($request->withQueryParams(['version' => 'Demiforce']))->getBody();
        $originalFont = (string) $lookup->process($request->withQueryParams(['version' => 'NeoDemiforce']))->getBody();
        self::assertSame('Final Fantasy II Demiforce', self::readFontNames($aliasFont)[1]);
        self::assertSame('Final Fantasy II NeoDemiforce', self::readFontNames($originalFont)[1]);
        foreach (['glyf', 'cmap', 'COLR', 'CPAL'] as $table) {
            self::assertSame(self::readFontTable($originalFont, $table), self::readFontTable($aliasFont, $table), $table);
        }
        foreach (['gfx/menu', 'gfx/enemy'] as $asset) {
            $request = new ServerRequest('GET', $base . $asset);
            $alias = $lookup->process($request->withQueryParams(['version' => 'Demiforce']));
            $original = $lookup->process($request->withQueryParams(['version' => 'NeoDemiforce']));
            self::assertSame(200, $alias->getStatusCode(), $asset);
            self::assertSame((string) $original->getBody(), (string) $alias->getBody(), $asset);
        }
        $stylesheet = $lookup->process(new ServerRequest('GET', $base . 'css/default'));
        self::assertSame(200, $stylesheet->getStatusCode());
        self::assertSame('text/css', explode(';', $stylesheet->getHeaderLine('content-type'))[0]);
        $css = (string) $stylesheet->getBody();
        self::assertStringContainsString('.ff-ui[data-ff-version="Demiforce"]', $css);
        self::assertStringContainsString('font-family: "Final Fantasy II Demiforce";', $css);
        self::assertStringContainsString('/ii/font?version=Demiforce', $css);
    }
    
    public function testCompatibleModifiedRomUsesItsOwnTextExpansionTable(): void {
        $source = Configuration::getRomPath('ii', 'ChaosRush');
        self::assertNotNull($source);
        $rom = file_get_contents($source);
        self::assertNotFalse($rom);
        $header = 16 + ((ord($rom[6]) & 4) !== 0
                ? 512
                : 0);
        // Change the first tile of the pair used in LegEater from a to o.
        $rom[$header + 0x3EEE2 + (0x52 - 0x3B)] = "\xB2";
        $path = tempnam(sys_get_temp_dir(), 'ff2-rom-');
        self::assertNotFalse($path);
        try {
            self::assertSame(strlen($rom), file_put_contents($path, $rom));
            Configuration::setRomPath('ii', $path, 'Patched');
            $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/ii/api/data?version=Patched');
            $document = Module::resolveToDOMWriter($url)->toDocument();
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('sf2', Catalog::XML_NAMESPACE);
            self::assertSame('LegEoter', $xpath->evaluate('string(//sf2:enemy[@id="0"]/@name)'));
        } finally {
            unlink($path);
        }
    }
}
