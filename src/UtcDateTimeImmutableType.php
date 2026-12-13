<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\DoctrineDbal;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;

/** UTC instants with six fractional digits, independent of PHP's default timezone.
 * Instants UTC à six décimales, indépendants du fuseau par défaut de PHP.
 */
final class UtcDateTimeImmutableType extends DateTimeImmutableType
{
    public const NAME = 'ender_datetime_immutable_utc';
    private const FORMAT = 'Y-m-d H:i:s.u';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return match (true) {
            $platform instanceof AbstractMySQLPlatform => 'DATETIME(6)',
            $platform instanceof SQLitePlatform => 'DATETIME',
            default => throw ExceptionMessages::Attach(
                new \LogicException('The UTC microsecond type supports MySQL and SQLite.'),
                'ender.doctrine.date_platform_unsupported',
            ),
        };
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!$value instanceof DateTimeImmutable) {
            throw InvalidType::new($value, self::NAME, ['null', DateTimeImmutable::class]);
        }
        return $value->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateTimeImmutable) {
            return $value->setTimezone(new DateTimeZone('UTC'));
        }
        if (!is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', DateTimeImmutable::class]);
        }
        // MySQL DATETIME(0) values can also be read without inventing fractions.
        // Accepte également les valeurs sans fraction, mais jamais une date invalide.
        $format = str_contains($value, '.') ? self::FORMAT : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format($format) !== $value) {
            throw InvalidFormat::new($value, self::NAME, self::FORMAT);
        }
        return $date;
    }
}
