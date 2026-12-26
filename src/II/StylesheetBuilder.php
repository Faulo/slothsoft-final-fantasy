<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use RuntimeException;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\Configuration;

final class StylesheetBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args): ExecutableStrategies {
        $css = file_get_contents(dirname(__DIR__, 2) . '/assets/ii/css/default.css');
        if ($css === false) {
            throw new RuntimeException('Could not read the Final Fantasy II stylesheet.');
        }
        foreach (Configuration::getRomVersions() as $version) {
            $selector = addcslashes($version, "\\\"");
            $family = 'Final Fantasy II ' . $selector;
            $query = rawurlencode($version);
            $css .= "\n" . <<<CSS
                @font-face {
                    font-family: "$family";
                    src: url("/slothsoft@final-fantasy/ii/font?version=$query") format("truetype");
                    font-display: swap;
                }

                .ff-ui[data-ff-version="$selector"] {
                    font-family: "$family", monospace;
                }

                CSS;
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromString($css), 'default.css'));
    }
}
