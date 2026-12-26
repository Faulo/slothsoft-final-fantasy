<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Slothsoft\Core\IO\Sanitizer\StringSanitizer;

final class EnemySpriteParameters extends VersionParameters {
    /** @return array<string, StringSanitizer> */
    protected function createValueSanitizers(): array {
        return parent::createValueSanitizers() + ['id' => new StringSanitizer('0')];
    }
}
