<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMDocument;
use DOMException;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\RomOutputCache;
use SplFileInfo;

/** @internal */
final class CatalogBuilder implements ExecutableBuilderStrategyInterface {
    /** @throws DOMException */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        $configured = $version !== null && Configuration::getRomPath('ii', $version) !== null;
        $asset = (string) $context->getUrlPath();
        $glyphId = null;
        $transparent = false;
        if ($asset === '/ii/gfx/menu') {
            $id = $typedArgs->get('id');
            $background = $typedArgs->get('transparent');
            if (is_string($id) && preg_match('/^0x[0-9a-f]{2}$/iD', $id) === 1) {
                $glyphId = (int) hexdec(substr($id, 2));
            } elseif (is_string($id) && preg_match('/^[1-9][0-9]{0,2}$/D', $id) === 1) {
                $glyphId = (int) $id;
            }
            if ($glyphId === null || $glyphId < Catalog::FIRST_MENU_TILE || $glyphId > Catalog::LAST_MENU_TILE) {
                throw new HttpStatusException('The menu glyph ID must be between 0x6E and 0xFF.', 400);
            }
            if ($background !== '0' && $background !== '1') {
                throw new HttpStatusException('Choose 0 or 1 for the transparent menu background.', 400);
            }
            $transparent = $background === '1';
        }
        try {
            $cache = RomOutputCache::forConfiguredRom('ii', $version);
            assert($version !== null, 'Final Fantasy II ROMs are only configured under an alias.');
            $catalog = static fn(string $rom): Catalog => new Catalog(new SplFileInfo($rom), $version);
            $fileVersion = rawurlencode($version);
            // The catalog and font contain the alias. The graphics depend only on the ROM.
            $alias = hash('sha256', $version);
            if ($glyphId !== null) {
                $glyph = $glyphId;
                $cacheName = "menu-$glyph-" . ($transparent
                        ? 'transparent'
                        : 'opaque') . '.png';
                $fileName = "menu-$fileVersion-$glyph.png";
                $generate = static fn(string $rom): string => $catalog($rom)->menuGlyph($glyph, $transparent);
            } elseif ($asset === '/ii/font') {
                $cacheName = "font-$alias.ttf";
                $fileName = "final-fantasy-ii-$fileVersion.ttf";
                $generate = static fn(string $rom): string => $catalog($rom)->menuFont();
            } elseif ($asset === '/ii/gfx/item-icon-masks') {
                $cacheName = 'item-icon-masks.png';
                $fileName = "item-icon-masks-$fileVersion.png";
                $generate = static fn(string $rom): string => $catalog($rom)->itemIconMasks();
            } elseif ($asset === '/ii/gfx/menu-tiles') {
                $cacheName = 'menu-tiles.png';
                $fileName = "menu-tiles-$fileVersion.png";
                $generate = static fn(string $rom): string => $catalog($rom)->menuTileSheet();
            } else {
                $cacheName = "catalog-$alias.xml";
                $fileName = 'final-fantasy-ii.xml';
                $generate = static fn(string $rom): string => self::serialize($catalog($rom)->toDocument());
            }
            return new ExecutableStrategies(new FileWriterResultBuilder($cache->get($cacheName, $generate), $fileName));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            if ($asset !== '/ii/api/data') {
                $message = $asset === '/ii/font'
                    ? 'The menu font is currently unavailable.'
                    : 'The menu graphics are currently unavailable.';
                throw new HttpStatusException($message, 503);
            }
            $document = Catalog::createDocument($version ?? '');
            $document->documentElement?->appendChild($document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:unavailable', 'Game data is currently unavailable.'));
            if ($configured) {
                error_log('Final Fantasy II: ' . $exception->getMessage());
            }
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromDocument($document), 'final-fantasy-ii.xml'));
    }
    
    /** @throws RuntimeException */
    public static function serialize(DOMDocument $document): string {
        $xml = $document->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Could not serialize the Final Fantasy II document.');
        }
        return $xml;
    }
}
