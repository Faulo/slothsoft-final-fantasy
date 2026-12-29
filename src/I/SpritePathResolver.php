<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Exception\AssetPathNotFoundException;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\PathResolverStrategyInterface;
use Slothsoft\Farah\Module\Manifest\ManifestVocabulary;
use Slothsoft\FinalFantasy\VersionParameters;

/** @internal */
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
        $child = LeanElement::createOneFromArray(ManifestVocabulary::TAG_CUSTOM_ASSET, [
            ManifestVocabulary::ATTR_NAME => $name,
            ManifestVocabulary::ATTR_EXECUTABLE_BUILDER => $type['builder'],
            ManifestVocabulary::ATTR_PARAMETER_FILTER => VersionParameters::class
        ]);
        $context->normalizeManifestElement($child);
        return $child;
    }
}
