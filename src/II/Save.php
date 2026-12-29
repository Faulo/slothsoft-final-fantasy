<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use InvalidArgumentException;

/**
 * Edits the four independent slots in the 8 KiB NES battery format.
 *
 * @internal
 */
final readonly class Save {
    public const SIZE = 8192;
    private const SLOT_SIZE = 0x300;
    private const CHARACTER_SIZE = 0x40;
    private const STATS = [
        'hp' => [0x08, 2, 9999], 'max-hp' => [0x0A, 2, 9999],
        'mp' => [0x0C, 2, 999], 'max-mp' => [0x0E, 2, 999],
        'strength' => [0x10, 1, 99], 'agility' => [0x11, 1, 99], 'stamina' => [0x12, 1, 99],
        'intelligence' => [0x13, 1, 99], 'spirit' => [0x14, 1, 99], 'magic' => [0x15, 1, 99],
    ];
    private const EQUIPMENT = [
        'head' => 0x19, 'body' => 0x1A, 'hands' => 0x1B, 'right-hand' => 0x1C, 'left-hand' => 0x1D, 'item-1' => 0x1E, 'item-2' => 0x1F,
    ];
    private const SKILLS = ['unarmed', 'shield', 'knife', 'staff', 'spear', 'sword', 'axe', 'bow', 'evasion', 'magic-evasion'];
    
    /** Throws InvalidArgumentException unless the contents are a supported battery save. */
    public static function validate(string $contents): void {
        new self($contents);
    }
    
    public function __construct(private string $bytes) {
        if (strlen($bytes) !== self::SIZE) {
            throw new InvalidArgumentException('Choose an 8 KiB NES battery save (.sav).');
        }
        if ($this->validSlots() === []) {
            throw new InvalidArgumentException('The battery save contains no valid Final Fantasy II slots.');
        }
    }
    
    /** @return list<int> */
    public function validSlots(): array {
        $slots = [];
        for ($slot = 1; $slot <= 4; $slot++) {
            $data = substr($this->bytes, $slot * self::SLOT_SIZE, self::SLOT_SIZE);
            if ($data[0x2FE] === "\x5A" && self::sum($data) === 255) {
                $slots[] = $slot;
            }
        }
        return $slots;
    }
    
    /** @return array{gil: int, inventory: list<int>, characters: list<array{index: int, id: int, name: string, active: bool, stats: array<string, int>, equipment: array<string, int>, skills: array<string, array{level: int, experience: int}>, spells: list<array{id: int, level: int, experience: int}>}>} */
    public function read(int $slot): array {
        $data = $this->slot($slot);
        $inventory = array_map(ord(...), str_split(substr($data, 0x60, 32)));
        $characters = [];
        for ($index = 0; $index < 4; $index++) {
            $base = 0x100 + $index * self::CHARACTER_SIZE;
            $growth = $base + 0x100;
            $stats = [];
            foreach (self::STATS as $name => [$offset, $size]) {
                $stats[$name] = self::number($data, $base + $offset, $size);
            }
            $equipment = [];
            foreach (self::EQUIPMENT as $name => $offset) {
                $equipment[$name] = ord($data[$base + $offset]);
            }
            $skills = [];
            foreach (self::SKILLS as $skill => $name) {
                $offset = self::skillOffset($growth, $skill);
                $skills[$name] = ['level' => ord($data[$offset]) + 1, 'experience' => ord($data[$offset + 1])];
            }
            $spells = [];
            for ($spell = 0; $spell < 16; $spell++) {
                $raw = ord($data[$base + 0x30 + $spell]);
                $offset = $growth + 0x10 + $spell * 2;
                $spells[] = [
                    'id' => $raw >= 0xC0 ? $raw - 0xBF : $raw,
                    'level' => ord($data[$offset]) + 1, 'experience' => ord($data[$offset + 1]),
                ];
            }
            $characters[] = [
                'index' => $index, 'id' => ord($data[$base]) & 15, 'name' => substr($data, $base + 2, 6),
                'active' => (ord($data[$growth + 0x35]) & 0x80) === 0,
                'stats' => $stats, 'equipment' => $equipment, 'skills' => $skills, 'spells' => $spells,
            ];
        }
        return ['gil' => self::number($data, 0x1C, 3), 'inventory' => $inventory, 'characters' => $characters];
    }
    
    /**
     * Apply a partial edit. The original slot and the other battery bytes stay available if validation fails.
     *
     * @param array<array-key, mixed> $updates
     * @param array<int, string> $itemKinds
     */
    public function withChanges(int $slot, array $updates, array $itemKinds): string {
        $data = $this->slot($slot);
        foreach ($updates as $group => $fields) {
            if ($group === 'gil') {
                $gil = self::integer($fields, 0, 9999999, 'Gil');
                $data = substr_replace($data, substr(pack('V', $gil), 0, 3), 0x1C, 3);
                continue;
            }
            if (! is_array($fields) || ($group !== 'inventory' && $group !== 'characters')) {
                throw new InvalidArgumentException('Unknown save field.');
            }
            foreach ($fields as $index => $value) {
                if (! is_int($index) || $index < 0 || $index >= ($group === 'inventory' ? 32 : 4)) {
                    throw new InvalidArgumentException('Unknown inventory slot or party member.');
                }
                if ($group === 'inventory') {
                    self::writeItem($data, 0x60 + $index, $value, 'inventory', $itemKinds);
                } elseif (is_array($value)) {
                    self::writeCharacter($data, $index, $value, $itemKinds);
                } else {
                    throw new InvalidArgumentException('Invalid party member fields.');
                }
            }
        }
        $data[0x2FF] = chr(255 - self::sum(substr($data, 0, 0x2FF)));
        return substr_replace($this->bytes, $data, $slot * self::SLOT_SIZE, self::SLOT_SIZE);
    }
    
    /**
     * @param array<array-key, mixed> $updates
     * @param array<int, string> $itemKinds
     */
    private static function writeCharacter(string &$data, int $index, array $updates, array $itemKinds): void {
        $base = 0x100 + $index * self::CHARACTER_SIZE;
        $growth = $base + 0x100;
        if ((ord($data[$growth + 0x35]) & 0x80) !== 0) {
            throw new InvalidArgumentException('This party slot is inactive.');
        }
        foreach ($updates as $group => $fields) {
            if (! is_array($fields)) {
                throw new InvalidArgumentException('Invalid character fields.');
            }
            switch ($group) {
                case 'stats':
                    foreach ($fields as $name => $value) {
                        [$offset, $size, $max] = self::STATS[$name] ?? throw new InvalidArgumentException('Unknown character stat.');
                        $current = self::number($data, $base + $offset, $size);
                        $number = self::integer($value, 0, max($max, $current), $name);
                        if ($number > $max && $number !== $current) {
                            throw new InvalidArgumentException("Invalid value for $name.");
                        }
                        $data = substr_replace($data, substr(pack('V', $number), 0, $size), $base + $offset, $size);
                    }
                    foreach (['hp' => 0x08, 'mp' => 0x0C] as $name => $offset) {
                        if ((isset($fields[$name]) || isset($fields["max-$name"])) && self::number($data, $base + $offset, 2) > self::number($data, $base + $offset + 2, 2)) {
                            throw new InvalidArgumentException('Current HP and MP must fit within their maximums.');
                        }
                    }
                    break;
                case 'equipment':
                    foreach ($fields as $name => $value) {
                        $offset = self::EQUIPMENT[$name] ?? throw new InvalidArgumentException('Unknown equipment slot.');
                        self::writeItem($data, $base + $offset, $value, (string) $name, $itemKinds);
                    }
                    break;
                case 'skills':
                    foreach ($fields as $name => $value) {
                        $skill = array_search($name, self::SKILLS, true);
                        if ($skill === false || ! is_array($value)) {
                            throw new InvalidArgumentException('Unknown skill or invalid skill fields.');
                        }
                        self::writeGrowth($data, self::skillOffset($growth, $skill), $value);
                    }
                    break;
                case 'spells':
                    foreach ($fields as $spell => $value) {
                        if (! is_int($spell) || $spell < 0 || $spell >= 16 || ! is_array($value)) {
                            throw new InvalidArgumentException('Unknown spell slot or invalid spell fields.');
                        }
                        self::writeSpell($data, $base + 0x30 + $spell, $growth + 0x10 + 2 * $spell, $value);
                    }
                    break;
                default:
                    throw new InvalidArgumentException('Unknown character field.');
            }
        }
    }
    
    /**
     * @param array<int, string> $itemKinds
     */
    private static function writeItem(string &$data, int $offset, mixed $value, string $slot, array $itemKinds): void {
        $item = self::integer($value, 0, 255, 'Item ID');
        if ($data[$offset] === chr($item)) {
            return;
        }
        $kind = $itemKinds[$item] ?? '';
        $allowed = match ($slot) {
            'head', 'body', 'hands' => $kind === $slot,
            'right-hand', 'left-hand' => $kind === 'weapon' || $kind === 'shield',
            'item-1', 'item-2' => in_array($kind, ['consumable', 'tome', 'key'], true),
            default => $kind !== '',
        };
        if ($item !== 0 && ! $allowed) {
            throw new InvalidArgumentException('The item does not fit the selected slot.');
        }
        $data[$offset] = chr($item);
        if ($kind === 'key') {
            $flag = 0x1A + intdiv($item, 8);
            $data[$flag] = chr(ord($data[$flag]) | (1 << ($item % 8)));
        }
    }
    
    /** @param array<array-key, mixed> $fields */
    private static function writeSpell(string &$data, int $slot, int $growth, array $fields): void {
        if (array_key_exists('id', $fields)) {
            $id = self::integer($fields['id'], 0, 40, 'Spell ID');
            unset($fields['id']);
            if ($id === 0) {
                if ($data[$slot] !== "\0") {
                    $data[$slot] = $data[$growth] = $data[$growth + 1] = "\0";
                }
                return;
            }
            $code = chr(0xBF + $id);
            if ($data[$slot] !== $code) {
                $data[$slot] = $code;
                $data[$growth] = $data[$growth + 1] = "\0";
            }
        }
        if ($data[$slot] !== "\0") {
            self::writeGrowth($data, $growth, $fields);
        }
    }
    
    /** @param array<array-key, mixed> $fields */
    private static function writeGrowth(string &$data, int $offset, array $fields): void {
        foreach ($fields as $name => $value) {
            [$byte, $minimum, $maximum] = match ($name) {
                'level' => [$offset, 1, 16],
                'experience' => [$offset + 1, 0, 99],
                default => throw new InvalidArgumentException('Unknown progression field.'),
            };
            $current = ord($data[$byte]) + $minimum;
            $next = self::integer($value, $minimum, max($current, $maximum), (string) $name);
            if ($next > $maximum && $next !== $current) {
                throw new InvalidArgumentException("Invalid value for $name.");
            }
            $data[$byte] = chr($next - $minimum);
        }
    }
    
    private static function skillOffset(int $growth, int $skill): int {
        return $growth + ($skill < 8 ? $skill * 2 : 0x30 + ($skill - 8) * 2);
    }
    
    private function slot(int $slot): string {
        if (! in_array($slot, $this->validSlots(), true)) {
            throw new InvalidArgumentException('Choose a valid Final Fantasy II save slot.');
        }
        return substr($this->bytes, $slot * self::SLOT_SIZE, self::SLOT_SIZE);
    }
    
    private static function sum(string $bytes): int {
        return array_sum(array_map(ord(...), str_split($bytes))) & 255;
    }
    
    private static function number(string $data, int $offset, int $size): int {
        $result = 0;
        for ($byte = $size - 1; $byte >= 0; $byte--) {
            $result = ($result << 8) | ord($data[$offset + $byte]);
        }
        return $result;
    }
    
    private static function integer(mixed $value, int $minimum, int $maximum, string $field): int {
        if (is_string($value) && preg_match('/^[0-9]{1,7}$/D', $value)) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException("Invalid value for $field.");
        }
        return $value;
    }
}
