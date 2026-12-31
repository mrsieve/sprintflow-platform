<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case ProjectManager = 'project_manager';
    case ProductOwner = 'product_owner';
    case Developer = 'developer';
    case QA = 'qa';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::ProjectManager => 'Project Manager',
            self::ProductOwner => 'Product Owner',
            self::Developer => 'Developer',
            self::QA => 'QA',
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
