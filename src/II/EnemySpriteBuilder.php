<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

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

/** @internal */
final class EnemySpriteBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        $id = $typedArgs->get('id');
        if (! is_string($id) || preg_match('/^(0|[1-9][0-9]{0,2})$/D', $id) !== 1 || (int) $id > 127) {
            throw new HttpStatusException('Choose a Final Fantasy II enemy ID from 0 to 127.', 400);
        }
        try {
            $file = RomOutputCache::forConfiguredRom('ii', $version)
                ->get("enemy-$id.png", static fn(string $rom): string => EnemyGraphics::fromFile($rom)->getSprite((int) $id));
        } catch (InvalidArgumentException|RuntimeException) {
            throw new HttpStatusException('The enemy sprite is currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, "enemy-$id.png"));
    }
}
