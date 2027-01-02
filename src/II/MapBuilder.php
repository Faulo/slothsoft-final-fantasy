<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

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
use Slothsoft\FinalFantasy\RomOutputCache;
use SplFileInfo;

/** @internal */
final class MapBuilder implements ExecutableBuilderStrategyInterface {
    /** @throws DOMException */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $requested = $typedArgs->get('version');
        $version = $requested ?? '';
        $map = $typedArgs->get('map');
        if (! is_string($map) || ($map !== 'world' && (! preg_match('/^(0|[1-9][0-9]{0,2})$/D', $map) || (int) $map > 255))) {
            throw new HttpStatusException('Choose world or a Final Fantasy II map ID from 0 to 255.', 400);
        }
        $graphic = (string) $context->getUrlPath() === '/ii/gfx/map';
        try {
            $cache = RomOutputCache::forConfiguredRom('ii', $requested);
            $maps = static fn(string $rom): Maps => (new Catalog(new SplFileInfo($rom), $version))->maps();
            if ($graphic) {
                $file = $cache->get("map-$map.png", static fn(string $rom): string => $maps($rom)->png($map));
                return new ExecutableStrategies(new FileWriterResultBuilder($file, "map-$map.png"));
            }
            // The atlas contains the alias.
            $file = $cache->get('maps-' . hash('sha256', $version) . "-$map.xml",
                static fn(string $rom): string => CatalogBuilder::serialize($maps($rom)->toDocument($version, $map)));
            return new ExecutableStrategies(new FileWriterResultBuilder($file, 'final-fantasy-ii-maps.xml'));
        } catch (InvalidArgumentException|RuntimeException) {
            if ($graphic) {
                throw new HttpStatusException('The map graphics are currently unavailable.', 503);
            }
            $document = Maps::createDocument($version, $map);
            $document->documentElement?->appendChild($document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:unavailable', 'Maps are currently unavailable.'));
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromDocument($document), 'final-fantasy-ii-maps.xml'));
    }
}
