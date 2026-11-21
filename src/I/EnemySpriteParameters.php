<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\Core\IO\Sanitizer\StringSanitizer;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\AbstractMapParameterFilter;

final class EnemySpriteParameters extends AbstractMapParameterFilter {
    public static function isValidId(string $id): bool {
        return preg_match('/^(?:0|[1-9][0-9]{0,2})$/D', $id) === 1 && (int) $id <= 127;
    }
    
    /** @return array<string, StringSanitizer> */
    protected function createValueSanitizers(): array {
        return ['enemy' => new StringSanitizer('0')];
    }
}
