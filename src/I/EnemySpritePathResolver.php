<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Exception\AssetPathNotFoundException;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\DenyAllParameterFilter;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\LoadChildrenFromManifestTrait;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\PathResolverStrategyInterface;
use Slothsoft\Farah\Module\Manifest\Manifest;

final class EnemySpritePathResolver implements PathResolverStrategyInterface {
    use LoadChildrenFromManifestTrait;
    
    public function resolvePath(AssetInterface $context, string $name): LeanElement {
        if (! EnemySpriteParameters::isValidId($name)) {
            throw new AssetPathNotFoundException($context, $name);
        }
        $child = LeanElement::createOneFromArray(Manifest::TAG_CUSTOM_ASSET, [
            Manifest::ATTR_NAME => $name,
            Manifest::ATTR_EXECUTABLE_BUILDER => EnemySpriteBuilder::class,
            Manifest::ATTR_PARAMETER_FILTER => DenyAllParameterFilter::class
        ]);
        $context->normalizeManifestElement($child);
        return $child;
    }
}
