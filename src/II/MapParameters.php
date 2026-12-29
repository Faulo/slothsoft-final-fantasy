<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Slothsoft\Core\IO\Sanitizer\StringSanitizer;

/** @internal */
final class MapParameters extends VersionParameters {
    /** @return array<string, StringSanitizer> */
    protected function createValueSanitizers(): array {
        return parent::createValueSanitizers() + ['map' => new StringSanitizer('world')];
    }
}
