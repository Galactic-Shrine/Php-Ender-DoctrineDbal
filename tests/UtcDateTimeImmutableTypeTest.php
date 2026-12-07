<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\DoctrineDbal\Tests;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\TypeRegistry;
use GalacticShrine\Ender\DoctrineDbal\DateTimeTypes;
use GalacticShrine\Ender\DoctrineDbal\UtcDateTimeImmutableType;
use PHPUnit\Framework\TestCase;

final class UtcDateTimeImmutableTypeTest extends TestCase
{
    public function testRoundTripIgnoresDefaultTimezoneAndPreservesMicroseconds(): void
    {
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Auckland');
            $type = new UtcDateTimeImmutableType();
            foreach ([new MySQLPlatform(), new SQLitePlatform()] as $platform) {
                foreach (['2026-01-15T12:00:00.123456+01:00' => '2026-01-15 11:00:00.123456',
                    '2026-07-15T12:00:00.654321+02:00' => '2026-07-15 10:00:00.654321'] as $input => $sql) {
                    self::assertSame($sql, $type->convertToDatabaseValue(new DateTimeImmutable($input), $platform));
                    $loaded = $type->convertToPHPValue($sql, $platform);
                    self::assertSame('+00:00', $loaded->format('P'));
                    self::assertSame($sql, $loaded->format('Y-m-d H:i:s.u'));
                }
                self::assertNull($type->convertToDatabaseValue(null, $platform));
                self::assertNull($type->convertToPHPValue(null, $platform));
                self::assertSame('000000', $type->convertToPHPValue('2026-01-01 00:00:00', $platform)->format('u'));
            }
            self::assertSame('DATETIME(6)', $type->getSQLDeclaration([], new MySQLPlatform()));
            self::assertSame('DATETIME', $type->getSQLDeclaration([], new SQLitePlatform()));
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testRejectsNormalizedInvalidDate(): void
    {
        $this->expectException(\Doctrine\DBAL\Types\Exception\InvalidFormat::class);
        (new UtcDateTimeImmutableType())->convertToPHPValue('2026-02-31 00:00:00.123456', new MySQLPlatform());
    }

    public function testRegistrationIsIdempotentAndRejectsConflicts(): void
    {
        $registry = new TypeRegistry();
        DateTimeTypes::Register($registry);
        DateTimeTypes::Register($registry);
        self::assertInstanceOf(UtcDateTimeImmutableType::class, $registry->get(UtcDateTimeImmutableType::NAME));
        $other = new TypeRegistry([UtcDateTimeImmutableType::NAME => new \Doctrine\DBAL\Types\StringType()]);
        $this->expectException(\LogicException::class);
        DateTimeTypes::Register($other);
    }
}
