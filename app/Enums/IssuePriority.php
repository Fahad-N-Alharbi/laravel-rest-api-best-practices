<?php

namespace App\Enums;

use ValueError;

/**
 * Stored as an integer so that "ORDER BY priority" sorts by severity
 * and can use an index; exposed in the API as a readable label.
 */
enum IssuePriority: int
{
    case Low = 1;
    case Medium = 2;
    case High = 3;
    case Critical = 4;

    public function label(): string
    {
        return strtolower($this->name);
    }

    public static function fromLabel(string $label): self
    {
        foreach (self::cases() as $case) {
            if ($case->label() === $label) {
                return $case;
            }
        }

        throw new ValueError("\"{$label}\" is not a valid issue priority.");
    }

    /**
     * @return list<string>
     */
    public static function labels(): array
    {
        return array_map(fn (self $case): string => $case->label(), self::cases());
    }
}
