<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\ServerRequest;
use Slothsoft\Core\DOMHelper;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlAuthority;
use Slothsoft\Farah\Module\Module;
use Slothsoft\FarahTesting\Module\AbstractModuleTest;
use Slothsoft\FinalFantasy\I\GameData;
use Slothsoft\FinalFantasy\I\NesSpriteSheet;
use Slothsoft\FinalFantasy\I\XmlElements;

final class AssetsModuleTest extends AbstractModuleTest {
    protected static function getManifestAuthority(): FarahUrlAuthority {
        return FarahUrlAuthority::createFromVendorAndModule('slothsoft', 'final-fantasy');
    }
    
    /** @return array<string, array{\Slothsoft\Farah\FarahUrl\FarahUrl}> */
    public function assetLocalUrlProvider(): array {
        $assets = parent::assetLocalUrlProvider();
        $rom = Configuration::getRomPath('i');
        if ($rom === null || ! is_file($rom) || ! is_readable($rom)) {
            // PNG and font assets require a private ROM. Dedicated tests cover their lookup,
            // unavailable responses and actual rendered results.
            foreach (array_keys($assets) as $url) {
                if (preg_match('~^farah://slothsoft@final-fantasy/i/gfx/(?:class|enemy)/[0-9]+$~D', $url)) {
                    unset($assets[$url]);
                }
            }
            unset($assets['farah://slothsoft@final-fantasy/i/gfx/items']);
            unset($assets['farah://slothsoft@final-fantasy/i/gfx/cursor']);
            unset($assets['farah://slothsoft@final-fantasy/i/font']);
            unset($assets['farah://slothsoft@final-fantasy/i/gfx/map']);
        }
        return $assets;
    }
    
    /** @return array<array-key, array{string, string}> */
    public static function moduleLinks(): array {
        return (new self('testAssetHasValidLink'))->assetLinkProvider();
    }
    
    /** @dataProvider moduleLinks */
    public function testAssetHasValidLink(string $context, string $link): void {
        $rom = Configuration::getRomPath('i');
        if (($rom === null || ! is_readable($rom)) && (str_starts_with($link, '/slothsoft@final-fantasy/i/gfx/map?')
                || preg_match('~^/slothsoft@final-fantasy/i/gfx/(?:class|enemy)/[0-9]+$~D', $link))) {
            $this->expectException(\Slothsoft\Farah\Exception\HttpStatusException::class);
            $this->expectExceptionCode(503);
            Module::resolveToResult(FarahUrl::createFromReference('farah:/' . $link));
            return;
        }
        parent::testAssetHasValidLink($context, $link);
    }
    
    /** @runInSeparateProcess */
    public function testSpriteDirectoryIndexesListChildAssetsWithoutRom(): void {
        Configuration::setRomPath('i', null);
        foreach (['class' => 12, 'enemy' => 128] as $type => $count) {
            $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/gfx/' . $type);
            $request = (new ServerRequest('GET', $url))->withQueryParams([$type => '1']);
            $response = (new LookupAssetStrategy())->process($request);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('application/xml', explode(';', $response->getHeaderLine('Content-Type'))[0]);
            $document = new DOMDocument();
            self::assertTrue($document->loadXML((string) $response->getBody()));
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('sfm', DOMHelper::NS_FARAH_MODULE);
            $children = XmlElements::query($xpath, '/sfm:fragment-info/sfm:manifest-info');
            self::assertCount($count, $children);
            foreach ($children as $id => $child) {
                self::assertSame((string) $id, $child->getAttribute('name'));
                self::assertSame('/slothsoft@final-fantasy/i/gfx/' . $type . '/' . $id, $child->getAttribute('href'));
            }
        }
    }
    
    public function testDomainSchemaResolvesAtItsNamespaceLocation(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/schema/i/1.0');
        $document = Module::resolveToDOMWriter($url)->toDocument();
        self::assertNotNull($document->documentElement);
        self::assertSame('http://www.w3.org/2001/XMLSchema', $document->documentElement->namespaceURI);
        self::assertSame(GameData::XML_NAMESPACE, $document->documentElement->getAttribute('targetNamespace'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('xs', 'http://www.w3.org/2001/XMLSchema');
        $xpath->registerNamespace('ssv', 'http://schema.slothsoft.net/schema/versioning');
        self::assertSame('1.0', $xpath->evaluate('string(/xs:schema/xs:annotation/xs:appinfo/ssv:info/ssv:version)'));
        self::assertSame(GameData::XML_NAMESPACE, $xpath->evaluate('string(/xs:schema/xs:annotation/xs:appinfo/ssv:info/ssv:namespace)'));
        self::assertSame('sf1', $xpath->evaluate('string(/xs:schema/xs:annotation/xs:appinfo/ssv:info/ssv:prefix)'));
    }
    
    /** @runInSeparateProcess */
    public function testSpellDataResolvesWithSourcesForIneffectiveSpells(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/api/data');
        self::assertSame('/i/api/data', (string) Module::resolveToAsset($url)->getUrlPath());
        $document = Module::resolveToDOMWriter($url)->toDocument();
        self::assertTrue($document->schemaValidate(dirname(__DIR__) . '/assets/schema/i/1.0.xsd'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame(3.0, $xpath->evaluate('count(//sf1:effect-description[@source])'));
        $disassembly = 'https://github.com/Entroper/FF1Disassembly/blob/ea16eae0dc214eca85ad629cd8b778e3371797f7/Final%20Fantasy%20Disassembly/bank_0C.asm';
        foreach (['TMPR' => '#L8066-L8068', 'SABR' => '#L8066-L8068', 'XFER' => '#L8754-L8764'] as $spell => $lines) {
            $description = '//sf1:spell[@name="' . $spell . '"]/sf1:effect-description';
            self::assertSame($disassembly . $lines, $xpath->evaluate('string(' . $description . '/@source)'));
            self::assertSame('No effect.', $xpath->evaluate('string(' . $description . '/sf1:line)'));
        }
    }
    
    /** @runInSeparateProcess */
    public function testCatalogResolvesRomAbilitiesAndTheirEffects(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/api/data');
        self::assertSame('/i/api/data', (string) Module::resolveToAsset($url)->getUrlPath());
        $document = Module::resolveToDOMWriter($url)->toDocument();
        self::assertTrue($document->schemaValidate(dirname(__DIR__) . '/assets/schema/i/1.0.xsd'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame(64.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:spells/sf1:spell)'));
        self::assertSame(26.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:abilities/sf1:ability[sf1:effect-description/sf1:line])'));
        self::assertSame(0.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:editor)'));
        self::assertSame('FROST', $xpath->evaluate('string(//sf1:ability[@id="0"]/@name)'));
        self::assertSame('TORNADO', $xpath->evaluate('string(//sf1:ability[@id="25"]/@name)'));
        $cremate = '//sf1:ability[@id="13"][@name="CREMATE"][@hit="32"][@effectivity="24"][@element-mask="16"][@target="1"][@effect="1"]';
        self::assertSame('Deals 24-48 Fire damage to each party member.', $xpath->evaluate('string(' . $cremate . '/sf1:effect-description/sf1:line)'));
        self::assertSame('Inflicts Stone on one party member.', $xpath->evaluate('string(//sf1:ability[@name="GLANCE"]/sf1:effect-description/sf1:line)'));
        self::assertSame(2.0, $xpath->evaluate('count(//sf1:ability[@name="POISON"])'));
        self::assertSame('Inflicts Stone on each party member.', $xpath->evaluate('string(//sf1:ability[@id="14"][@name="POISON"]/sf1:effect-description/sf1:line)'));
        self::assertSame('Deals 68-136 Poison, Stone damage to each party member.', $xpath->evaluate('string(//sf1:ability[@id="16"][@name="POISON"]/sf1:effect-description/sf1:line)'));
    }
    
    /** @runInSeparateProcess */
    public function testCatalogResolvesEnemyStatsAndOrderedSpellbooks(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/api/data');
        self::assertSame('/i/api/data', (string) Module::resolveToAsset($url)->getUrlPath());
        $document = Module::resolveToDOMWriter($url)->toDocument();
        self::assertTrue($document->schemaValidate(dirname(__DIR__) . '/assets/schema/i/1.0.xsd'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame(128.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:enemies/sf1:enemy)'));
        self::assertSame(1.0, $xpath->evaluate('count(//sf1:enemy[@id="0"][@name="IMP"][@ai-id="255"][@spell-rate="0"][@ability-rate="0"][not(*)])'));
        self::assertSame(1.0, $xpath->evaluate('count(//sf1:enemy[@id="127"][@name="CHAOS"][@hp="2000"])'));
        self::assertSame(2.0, $xpath->evaluate('count(//sf1:enemy[@name="LICH"])'));
        $agama = '//sf1:enemy[@id="7"][@name="AGAMA"][@experience="2472"][@gold="1200"][@hp="296"][@morale="200"][@ai-id="1"][@evade="36"][@absorb="18"][@hits="2"][@hit="74"][@damage="31"][@critical="1"][@stored-attack-element-mask="0"][@attack-ailment-mask="0"][@category-mask="2"][@magic-defense="143"][@weakness-mask="32"][@resistance-mask="16"][@spell-rate="0"][@ability-rate="32"]';
        self::assertCount(4, XmlElements::query($xpath, $agama . '/sf1:ability-ref[@id="1"]'));
        self::assertSame('HEAT', $xpath->evaluate('string(//sf1:ability[@id = ' . $agama . '/sf1:ability-ref/@id]/@name)'));
        $phantom = '//sf1:enemy[@name="PHANTOM"][@spell-rate="64"][@ability-rate="64"]';
        self::assertCount(8, XmlElements::query($xpath, $phantom . '/sf1:spell-ref'));
        self::assertSame('XFER', $xpath->evaluate('string(//sf1:spell[@id = ' . $phantom . '/sf1:spell-ref[3]/@id]/@name)'));
        self::assertSame('BRAK', $xpath->evaluate('string(//sf1:spell[@id = ' . $phantom . '/sf1:spell-ref[4]/@id]/@name)'));
        self::assertCount(4, XmlElements::query($xpath, $phantom . '/sf1:ability-ref[@id="9"]'));
        $jimera = '//sf1:enemy[@name="JIMERA"]/sf1:ability-ref';
        self::assertCount(4, XmlElements::query($xpath, $jimera));
        self::assertCount(2, XmlElements::query($xpath, $jimera . '[position() mod 2 = 1][@id="13"]'));
        self::assertCount(2, XmlElements::query($xpath, $jimera . '[position() mod 2 = 0][@id="14"]'));
        self::assertSame('CREMATE', $xpath->evaluate('string(//sf1:ability[@id = ' . $jimera . '[1]/@id]/@name)'));
        self::assertSame('POISON', $xpath->evaluate('string(//sf1:ability[@id = ' . $jimera . '[2]/@id]/@name)'));
        self::assertSame(2.0, $xpath->evaluate('count(//sf1:enemy[@name="R.HYDRA"]/sf1:ability-ref[@id="13"])'));
        self::assertSame(4.0, $xpath->evaluate('count(//sf1:enemy[@name="FrWOLF"]/sf1:ability-ref[@id="0"])'));
    }
    
    /** @runInSeparateProcess */
    public function testDataWithoutConfiguredRomResolvesToValidUnavailableDocument(): void {
        Configuration::setRomPath('i', null);
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/api/data');
        $document = Module::resolveToDOMWriter($url)->toDocument();
        self::assertTrue($document->schemaValidate(dirname(__DIR__) . '/assets/schema/i/1.0.xsd'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        self::assertSame(1.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:unavailable)'));
        self::assertSame(0.0, $xpath->evaluate('count(/sf1:final-fantasy/sf1:weapons)'));
    }
    
    /** @runInSeparateProcess */
    public function testUtilityExampleResolvesWithoutPrivateRom(): void {
        Configuration::setRomPath('i', null);
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/examples/panels');
        self::assertSame('/i/examples/panels', (string) Module::resolveToAsset($url)->getUrlPath());
        $response = (new LookupAssetStrategy())->process(new ServerRequest('GET', $url));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/xhtml+xml', explode(';', $response->getHeaderLine('content-type'))[0]);
        $document = new DOMDocument();
        self::assertTrue($document->loadXML((string) $response->getBody()));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('html', 'http://www.w3.org/1999/xhtml');
        self::assertSame(2.0, $xpath->evaluate('count(//html:form[contains(@class, "ff-ui")])'));
        self::assertSame(2.0, $xpath->evaluate('count(//html:fieldset[contains(@class, "ff-ui")]//html:table)'));
        self::assertSame('/slothsoft@final-fantasy/i/css/default', $xpath->evaluate('string(//html:link[@rel="stylesheet"]/@href)'));
        self::assertSame(0.0, $xpath->evaluate('count(//html:a[not(starts-with(@href, "#"))] | //html:nav)'));
        self::assertSame(1.0, $xpath->evaluate('count(//html:a[@href="#palette"])'));
        self::assertSame(55.0, $xpath->evaluate('count(//html:section[@aria-label="Named NES palette"]//html:li)'));
    }
    
    public function testUtilityStylesheetResolves(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/css/default');
        $response = (new LookupAssetStrategy())->process(new ServerRequest('GET', $url));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/css', explode(';', $response->getHeaderLine('content-type'))[0]);
        self::assertStringContainsString('/slothsoft@final-fantasy/i/font', (string) $response->getBody());
    }
    
    public function testUtilityPaletteMatchesAllSpriteRendererColors(): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@final-fantasy/i/css/default');
        $response = (new LookupAssetStrategy())->process(new ServerRequest('GET', $url));
        $css = (string) $response->getBody();
        if (preg_match('/\.ff-ui\s*\{([^}]+)}/', $css, $block) !== 1) {
            self::fail('The FF UI palette block is missing.');
        }
        self::assertSame(55, preg_match_all('/--ff-([a-z-]+):\s*#([a-f0-9]{6});/i', $block[1], $colors));
        $namedColors = array_combine($colors[1], $colors[2]);
        self::assertSame('f8b800', $namedColors['gold']);
        self::assertSame('503000', $namedColors['brown']);
        self::assertSame('0000fc', $namedColors['blue']);
        self::assertSame('fcfcfc', $namedColors['white']);
        self::assertSame('7c7c7c', $namedColors['gray']);
        self::assertSame('000000', $namedColors['black']);
        
        $pngColors = [];
        for ($index = 0; $index < 64; $index += 4) {
            $palette = pack('C4', $index, $index + 1, $index + 2, $index + 3);
            $png = NesSpriteSheet::toTileStrip(str_repeat("\0", 16), $palette);
            $position = strpos($png, 'PLTE');
            self::assertNotFalse($position);
            foreach (str_split(substr($png, $position + 4, 12), 3) as $rgb) {
                $pngColors[] = bin2hex($rgb);
            }
        }
        $pngColors = array_values(array_unique($pngColors));
        $cssColors = array_values($namedColors);
        sort($pngColors);
        sort($cssColors);
        self::assertSame($pngColors, $cssColors, 'CSS must expose every renderer color without adding or changing RGB values.');
    }
}
