<?php

namespace App\Enums;

enum ProjectProfile: string
{
    case Formal = 'formal';
    case Standard = 'standard';
    case Lite = 'lite';

    public function label(): string
    {
        return match ($this) {
            self::Formal => 'Formal',
            self::Standard => 'Standard',
            self::Lite => 'Lite',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
