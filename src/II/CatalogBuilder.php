<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMException;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\Configuration;
use SplFileInfo;

final class CatalogBuilder implements ExecutableBuilderStrategyInterface {
    /** @throws DOMException */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        $version = VersionParameters::resolve($args);
        $path = $version === null ? null : Configuration::getRomPath('ii', $version);
        $asset = (string) $context->getUrlPath();
        $glyphId = null;
        $transparent = false;
        if ($asset === '/ii/gfx/menu') {
            $id = $args->get('id');
            $background = $args->get('transparent');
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
            if ($path === null || ! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException('The Final Fantasy II ROM is not configured or readable.');
            }
            $catalog = new Catalog(new SplFileInfo($path), $version);
            $fileVersion = rawurlencode($version);
            if ($glyphId !== null) {
                $file = FileInfoFactory::createFromString($catalog->menuGlyph($glyphId, $transparent));
                return new ExecutableStrategies(new FileWriterResultBuilder($file, "menu-$fileVersion-$glyphId.png"));
            }
            if ($asset === '/ii/font') {
                $file = FileInfoFactory::createFromString($catalog->menuFont());
                return new ExecutableStrategies(new FileWriterResultBuilder($file, "final-fantasy-ii-$fileVersion.ttf"));
            }
            if ($asset === '/ii/gfx/item-icon-masks') {
                $file = FileInfoFactory::createFromString($catalog->itemIconMasks());
                return new ExecutableStrategies(new FileWriterResultBuilder($file, "item-icon-masks-$fileVersion.png"));
            }
            if ($asset === '/ii/gfx/menu-tiles') {
                $file = FileInfoFactory::createFromString($catalog->menuTileSheet());
                return new ExecutableStrategies(new FileWriterResultBuilder($file, "menu-tiles-$fileVersion.png"));
            }
            $document = $catalog->toDocument();
        } catch (InvalidArgumentException|RuntimeException $exception) {
            if ($asset !== '/ii/api/data') {
                $message = $asset === '/ii/font' ? 'The menu font is currently unavailable.' : 'The menu graphics are currently unavailable.';
                throw new HttpStatusException($message, 503);
            }
            $document = Catalog::createDocument($version ?? '');
            $document->documentElement?->appendChild($document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:unavailable', 'Game data is currently unavailable.'));
            if ($path !== null) {
                error_log('Final Fantasy II: ' . $exception->getMessage());
            }
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromDocument($document), 'final-fantasy-ii.xml'));
    }
}
