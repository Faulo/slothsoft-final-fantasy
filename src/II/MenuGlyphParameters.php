<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Slothsoft\Core\IO\Sanitizer\SanitizerInterface;
use Slothsoft\Core\IO\Sanitizer\StringSanitizer;

/** @internal */
final class MenuGlyphParameters extends VersionParameters {
    /** @return array<string, SanitizerInterface> */
    protected function createValueSanitizers(): array {
        return parent::createValueSanitizers() + [
                'id' => new StringSanitizer('0x6E'),
                'transparent' => new StringSanitizer('0'),
            ];
    }
}
