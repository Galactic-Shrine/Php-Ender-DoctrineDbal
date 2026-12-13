<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\DoctrineDbal;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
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
                throw ExceptionMessages::Attach(
                    new \LogicException('The Ender UTC date type is already registered by another implementation.'),
                    'ender.doctrine.date_type_conflict',
                );
            }
            return;
        }
        $registry->register($name, UtcDateTimeImmutableType::class);
    }
}
