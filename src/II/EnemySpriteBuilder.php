<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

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

final class EnemySpriteBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        $version = VersionParameters::resolve($args);
        $id = $args->get('id');
        if (! is_string($id) || preg_match('/^(0|[1-9][0-9]{0,2})$/D', $id) !== 1 || (int) $id > 127) {
            throw new HttpStatusException('Choose a Final Fantasy II enemy ID from 0 to 127.', 400);
        }
        try {
            $path = $version === null ? null : Configuration::getRomPath('ii', $version);
            if ($path === null || ! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException('The Final Fantasy II ROM is not configured or readable.');
            }
            $sprite = EnemyGraphics::fromFile($path)->getSprite((int) $id);
        } catch (InvalidArgumentException|RuntimeException) {
            throw new HttpStatusException('The enemy sprite is currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromString($sprite), "enemy-$id.png"));
    }
}
