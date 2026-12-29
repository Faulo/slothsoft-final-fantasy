<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use RuntimeException;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\I\MenuFont;

class StylesheetBuilder implements ExecutableBuilderStrategyInterface {
    protected const GAME = 'i';
    
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        $game = static::GAME;
        $number = strtoupper($game);
        $css = file_get_contents(dirname(__DIR__) . "/assets/$game/css/default.css");
        if ($css === false) {
            throw new RuntimeException("Could not read the Final Fantasy $number stylesheet.");
        }
        foreach (Configuration::getRomVersions($game) as $version) {
            $selector = addcslashes($version, "\\\"");
            $family = addcslashes(MenuFont::family($number, $version), "\\\"");
            $query = rawurlencode($version);
            $css .= "\n" . <<<CSS
                @font-face {
                    font-family: "$family";
                    src: url("/slothsoft@final-fantasy/$game/font?version=$query") format("truetype");
                    font-display: swap;
                }

                CSS;
            $css .= $game === 'i' ? <<<CSS
                [data-ff-game="i"][data-ff-version="$selector"] {
                    --ff-i-font: "$family";
                    --ff-i-cursor: url("/slothsoft@final-fantasy/i/gfx/cursor?version=$query");
                    --ff-i-items: url("/slothsoft@final-fantasy/i/gfx/items?version=$query");
                }

                CSS
                : <<<CSS
                .ff-ui[data-ff-version="$selector"] {
                    font-family: "$family", monospace;
                }

                CSS;
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromString($css), 'default.css'));
    }
}
