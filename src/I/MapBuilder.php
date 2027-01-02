<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\RomOutputCache;

/**
 * Converts the configured ROM's map graphics to an opaque PNG on demand.
 *
 * @internal
 */
final class MapBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        $id = (string) $typedArgs->get('map');
        if ($id !== 'world' && ! preg_match('/^(?:[0-9]|[1-5][0-9]|60)$/D', $id)) {
            throw new HttpStatusException('Choose world or a map ID from 0 to 60.', 400);
        }
        $fileName = 'map-' . $id . '.png';
        try {
            $file = RomOutputCache::forConfiguredRom('i', $version)->get($fileName, static fn(string $path): string => GameData::fromFile($path)->getMap($id));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new HttpStatusException('Map graphics are currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, $fileName));
    }
}

