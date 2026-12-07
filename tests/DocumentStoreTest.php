<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineDbal\Tests;

use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;
use GalacticShrine\Ender\DoctrineDbal\DocumentStore;
use GalacticShrine\Ender\Storage\SqliteStore;
use GalacticShrine\Ender\Storage\Exception\StorageConflictException;
use PHPUnit\Framework\TestCase;

final class DocumentStoreTest extends TestCase
{
    public function testLegacySchemaAndTypedPayloadRemainCompatibleInBothDirections(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Native = new SqliteStore($Connection->getNativeConnection());
        $Native->InitializeSchema();
        $Data = ['text' => 'Étoiles 🌌', 'float' => 1.0, 'numeric' => '001', 'null' => null, 'nested' => [[], false]];
        $Native->Save('key', 0, $Data);
        $Dbal = new DocumentStore($Connection);
        $Dbal->InitializeSchema();
        self::assertSame(1, $Dbal->Revision('key'));
        self::assertSame(1, $Native->Revision('key'));
        self::assertSame(0, $Dbal->Revision('missing'));
        self::assertSame(0, $Native->Revision('missing'));
        self::assertSame(['revision' => 1, 'data' => $Data], $Dbal->Load('key'));
        self::assertSame(2, $Dbal->Save('key', 1, ['next' => true]));
        self::assertSame(['revision' => 2, 'data' => ['next' => true]], $Native->Load('key'));
        try { $Native->Save('key', 1, []); self::fail('Stale PDO write accepted'); }
        catch (StorageConflictException) { self::assertSame(2, $Dbal->Load('key')['revision']); }
        try { $Dbal->Save('key', 0, []); self::fail('Duplicate accepted'); }
        catch (StorageConflictException $Error) { self::assertNotNull($Error->getPrevious()); }
        try { $Dbal->Save('key', 1, []); self::fail('Stale DBAL write accepted'); }
        catch (StorageConflictException) { self::assertSame(['next' => true], $Native->Load('key')['data']); }
        self::assertSame(0, $Dbal->Load('missing')['revision']);
        self::assertSame(1, $Dbal->Save('Case', 0, ['value' => 1]));
        self::assertSame(1, $Dbal->Save('case', 0, ['value' => 2]));
        self::assertSame(1, $Dbal->Load('Case')['data']['value']);
        self::assertSame(2, $Dbal->Load('case')['data']['value']);
    }

    public function testConstructingDoesNotInitializeSchema(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        new DocumentStore($Connection);
        self::assertSame([], $Connection->createSchemaManager()->listTableNames());
    }

    public function testTransactionsAreRejectedWithoutCommittingCallerWork(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Store = new DocumentStore($Connection);
        $Store->InitializeSchema();
        $Connection->beginTransaction();
        try {
            foreach ([fn () => $Store->Save('key', 0, []), fn () => $Store->Load('key'), fn () => $Store->Revision('key'), fn () => $Store->InitializeSchema()] as $Operation) {
                try { $Operation(); self::fail('Active transaction accepted'); }
                catch (\LogicException) { self::assertTrue($Connection->isTransactionActive()); }
            }
        } finally { $Connection->rollBack(); }
        $Native = $Connection->getNativeConnection();
        $Native->beginTransaction();
        try {
            try { $Store->Save('key', 0, []); self::fail('Native transaction accepted'); }
            catch (\LogicException) { self::assertTrue($Native->inTransaction()); }
        } finally { $Native->rollBack(); }
        self::assertSame(0, $Store->Load('key')['revision']);
        $Connection->setAutoCommit(false);
        try { $Store->Load('key'); self::fail('Disabled autocommit accepted'); }
        catch (\LogicException) { self::assertFalse($Connection->isAutoCommit()); }
        finally { if ($Connection->isTransactionActive()) { $Connection->rollBack(); } $Connection->close(); }
    }

    public function testInvalidDataAndCorruptPersistenceFailWithoutSilentOverwrite(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Store = new DocumentStore($Connection);
        $Store->InitializeSchema();
        $Store->Save('key', 0, ['safe' => true]);
        foreach ([
            fn () => $Store->Save('key', 1, ['bad' => new \stdClass()]),
            fn () => $Store->Save('../key', 0, []),
            fn () => $Store->Save('key', PHP_INT_MAX, []),
        ] as $Operation) {
            try { $Operation(); self::fail('Invalid document accepted'); }
            catch (\InvalidArgumentException) { self::assertSame(['safe' => true], $Store->Load('key')['data']); }
        }
        $Connection->executeStatement('UPDATE ender_documents SET payload = ? WHERE document_key = ?', ['{broken', 'key']);
        $this->expectException(\RuntimeException::class);
        $Store->Load('key');
    }
}
