<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Exception\AssetPathNotFoundException;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\DenyAllParameterFilter;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\PathResolverStrategyInterface;
use Slothsoft\Farah\Module\Manifest\Manifest;

final class SpritePathResolver implements PathResolverStrategyInterface {
    private const SPRITES = [
        'class' => ['count' => 12, 'builder' => ClassSpriteBuilder::class],
        'enemy' => ['count' => 128, 'builder' => EnemySpriteBuilder::class]
    ];
    
    /** @return iterable<string> */
    public function loadChildren(AssetInterface $context): iterable {
        $type = self::SPRITES[$context->getUrlPath()->getName()];
        for ($id = 0; $id < $type['count']; $id++) {
            yield (string) $id;
        }
    }
    
    public function resolvePath(AssetInterface $context, string $name): LeanElement {
        $type = self::SPRITES[$context->getUrlPath()->getName()];
        if (! preg_match('/^(?:0|[1-9][0-9]{0,2})$/D', $name) || (int) $name >= $type['count']) {
            throw new AssetPathNotFoundException($context, $name);
        }
        $child = LeanElement::createOneFromArray(Manifest::TAG_CUSTOM_ASSET, [
            Manifest::ATTR_NAME => $name,
            Manifest::ATTR_EXECUTABLE_BUILDER => $type['builder'],
            Manifest::ATTR_PARAMETER_FILTER => DenyAllParameterFilter::class
        ]);
        $context->normalizeManifestElement($child);
        return $child;
    }
}
