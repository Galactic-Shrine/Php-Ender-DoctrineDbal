<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineDbal;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use GalacticShrine\Ender\Storage\DocumentCodec;
use GalacticShrine\Ender\Storage\Exception\StorageConflictException;
use GalacticShrine\Ender\Storage\RevisionAwareStoreInterface;

/** DBAL adapter for the existing Ender document schema. A dedicated autocommit connection is required. */
final class DocumentStore implements RevisionAwareStoreInterface
{
    private readonly bool $Mysql;

    public function __construct(private readonly Connection $Database)
    {
        $Platform = $Database->getDatabasePlatform();
        if (!$Platform instanceof SQLitePlatform && !$Platform instanceof AbstractMySQLPlatform) {
            throw ExceptionMessages::Attach(
                new \InvalidArgumentException('Document storage supports SQLite and MySQL platforms.'),
                'ender.storage.connection_incompatible',
            );
        }
        $this->Mysql = $Platform instanceof AbstractMySQLPlatform;
        $this->AssertConnection();
    }

    /** Explicit provisioning only. Existing compatible tables and data are retained. */
    public function InitializeSchema(): void
    {
        $this->AssertConnection();
        $Sql = $this->Mysql
            ? 'CREATE TABLE IF NOT EXISTS ender_documents (
                document_key VARBINARY(100) PRIMARY KEY NOT NULL, revision BIGINT NOT NULL,
                payload MEDIUMBLOB NOT NULL, CHECK (revision > 0)) ENGINE=InnoDB'
            : 'CREATE TABLE IF NOT EXISTS ender_documents (
                document_key TEXT PRIMARY KEY COLLATE BINARY NOT NULL,
                revision INTEGER NOT NULL CHECK (revision > 0), payload TEXT NOT NULL)';
        $this->Database->executeStatement($Sql);
    }

    public function Revision(string $Key): int
    {
        DocumentCodec::CheckKey($Key);
        $this->AssertConnection();
        $Value = $this->Database->fetchOne('SELECT revision FROM ender_documents WHERE document_key = ?', [$Key], [ParameterType::STRING]);
        if ($Value === false) { return 0; }
        $Revision = filter_var($Value, FILTER_VALIDATE_INT);
        if ($Revision === false || $Revision < 1) {
            throw ExceptionMessages::Attach(
                new \RuntimeException('Invalid persisted document revision.'),
                'ender.storage.stored_revision_invalid',
            );
        }
        return $Revision;
    }

    public function Load(string $Key): array
    {
        DocumentCodec::CheckKey($Key);
        $this->AssertConnection();
        $Row = $this->Database->fetchAssociative(
            'SELECT revision, payload FROM ender_documents WHERE document_key = ?',
            [$Key], [ParameterType::STRING]
        );
        if ($Row === false) { return ['revision' => 0, 'data' => []]; }
        $Revision = filter_var($Row['revision'], FILTER_VALIDATE_INT);
        $Payload = $Row['payload'];
        if (is_resource($Payload)) { $Payload = stream_get_contents($Payload); }
        if ($Revision === false || $Revision < 1 || !is_string($Payload)) {
            throw ExceptionMessages::Attach(
                new \RuntimeException('Invalid persisted document.'),
                'ender.storage.stored_document_invalid',
            );
        }
        return ['revision' => $Revision, 'data' => DocumentCodec::Decode($Payload)];
    }

    public function Save(string $Key, int $ExpectedRevision, array $Data): int
    {
        DocumentCodec::CheckKey($Key);
        DocumentCodec::CheckRevision($ExpectedRevision);
        $this->AssertConnection();
        $Payload = DocumentCodec::Encode($Data);
        if ($ExpectedRevision === 0) {
            try {
                $Changed = $this->Database->executeStatement(
                    'INSERT INTO ender_documents (document_key, revision, payload) VALUES (?, 1, ?)',
                    [$Key, $Payload], [ParameterType::STRING, ParameterType::STRING]
                );
            } catch (UniqueConstraintViolationException $Error) {
                throw StorageConflictException::ForPublicMessage('ender.storage.document_exists', 'This document already exists.', 'Document already exists.', 0, $Error);
            }
        } else {
            $Changed = $this->Database->executeStatement(
                'UPDATE ender_documents SET revision = ?, payload = ? WHERE document_key = ? AND revision = ?',
                [$ExpectedRevision + 1, $Payload, $Key, $ExpectedRevision],
                [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER]
            );
        }
        if ($Changed !== 1) { throw StorageConflictException::ForPublicMessage('ender.storage.document_write_conflict', 'The document has changed. Reload it and retry.', 'Document changed concurrently.'); }
        return $ExpectedRevision + 1;
    }

    private function AssertConnection(): void
    {
        if (!$this->Database->isAutoCommit() || $this->Database->isTransactionActive()) {
            throw ExceptionMessages::Attach(
                new \LogicException('Document storage requires autocommit and no caller-owned transaction.'),
                'ender.storage.write_requires_independent_operation',
            );
        }
        // Also reject a transaction started directly on the native PDO connection.
        $Native = $this->Database->getNativeConnection();
        if ($Native instanceof \PDO && ($Native->inTransaction()
            || $this->Mysql && !(bool) $Native->getAttribute(\PDO::ATTR_AUTOCOMMIT))) {
            throw ExceptionMessages::Attach(
                new \LogicException('Document storage requires native autocommit and no caller-owned transaction.'),
                'ender.storage.write_requires_independent_operation',
            );
        }
    }
}
