<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\DoctrineDbal;

use Doctrine\DBAL\Types\TypeRegistry;

/** Opt-in registration: never replaces Doctrine's standard date types.
 * Enregistrement explicite sans remplacer les types standard de Doctrine.
 */
final class DateTimeTypes
{
    public static function Register(TypeRegistry $registry): void
    {
        $name = UtcDateTimeImmutableType::NAME;
        if ($registry->has($name)) {
            if (!$registry->get($name) instanceof UtcDateTimeImmutableType) {
                throw new \LogicException('The Ender UTC date type is already registered by another implementation.');
            }
            return;
        }
        $registry->register($name, UtcDateTimeImmutableType::class);
    }
}
