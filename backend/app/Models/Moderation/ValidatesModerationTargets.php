<?php

namespace App\Models\Moderation;

use Illuminate\Database\Eloquent\Casts\Attribute;
use InvalidArgumentException;

trait ValidatesModerationTargets
{
    public const TARGET_TYPES = [
        'user', 'tracker', 'entry', 'post', 'comment', 'message', 'creator_profile', 'product', 'product_version',
    ];

    protected function allowedTargetTypeAttribute(): Attribute
    {
        return Attribute::make(get: self::validateTargetType(...), set: self::validateTargetType(...));
    }

    private static function validateTargetType(?string $type): ?string
    {
        if ($type !== null && ! in_array($type, static::supportedTargetTypes(), true)) {
            throw new InvalidArgumentException('Unsupported moderation target type.');
        }

        return $type;
    }

    protected static function supportedTargetTypes(): array
    {
        return self::TARGET_TYPES;
    }

    public static function getActualClassNameForMorph($class)
    {
        return parent::getActualClassNameForMorph(self::validateTargetType($class));
    }
}
