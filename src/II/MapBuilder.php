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

final class MapBuilder implements ExecutableBuilderStrategyInterface {
    /** @throws DOMException */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        $version = VersionParameters::resolve($args) ?? '';
        $map = $args->get('map', 'world');
        if (! is_string($map) || ($map !== 'world' && (! preg_match('/^(0|[1-9][0-9]{0,2})$/D', $map) || (int) $map > 255))) {
            throw new HttpStatusException('Choose world or a Final Fantasy II map ID from 0 to 255.', 400);
        }
        $graphic = (string) $context->getUrlPath() === '/ii/gfx/map';
        try {
            $path = $version === '' ? null : Configuration::getRomPath('ii', $version);
            if ($path === null || ! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException('The Final Fantasy II ROM is not configured or readable.');
            }
            $maps = (new Catalog(new SplFileInfo($path), $version))->maps();
            if ($graphic) {
                return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromString($maps->png($map)), "map-$map.png"));
            }
            $document = $maps->toDocument($version, $map);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            if ($graphic) {
                throw new HttpStatusException('The map graphics are currently unavailable.', 503);
            }
            $document = Maps::createDocument($version, $map);
            $document->documentElement?->appendChild($document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:unavailable', 'Maps are currently unavailable.'));
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromDocument($document), 'final-fantasy-ii-maps.xml'));
    }
}
