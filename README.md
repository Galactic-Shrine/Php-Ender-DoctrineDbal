# Ender Doctrine DBAL

Package optionnel **ender/doctrine-dbal** : PHP ^8.4, Doctrine DBAL ^4.6 et ender/storage. Version verrouillée : DBAL 4.6.0.

```php
use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;
use GalacticShrine\Ender\DoctrineDbal\DocumentStore;

$Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'path' => $Project . '/var/documents.sqlite']);
$Store = new DocumentStore($Connection);
// Provisionnement explicite seulement : $Store->InitializeSchema();
$Snapshot = $Store->Load('app.settings');
$Store->Save('app.settings', $Snapshot['revision'], ['locale' => 'fr']);
```

Pour MySQL : driver=pdo_mysql, host, port, dbname, user, password, charset=utf8mb4. L'application fournit ses paramètres privés.

DocumentStore conserve la table ender_documents de l'alpha.12, ses clés sensibles à la casse, ses révisions et ses payloads JSON typés. Les données PDO SQLite/MySQL sont compatibles dans les deux sens. InitializeSchema crée une table absente ; il n'altère pas un schéma existant.

Le contrat VersionedStoreInterface permet de réutiliser Configuration, Odyssey et StorageMigration. JSON et YAML restent autonomes.

Une connexion dédiée en autocommit est requise. Les transactions DBAL ou PDO actives et l'autocommit désactivé sont refusés sans commit du travail de l'appelant. Les conflits d'unicité/révision deviennent StorageConflictException ; les autres erreurs SQL se propagent. SQLite et MySQL sont les plateformes validées.

[Guide complet](../Php-Ender-Documentation/DOCTRINE.md).

## Instants UTC avec microsecondes

`UtcDateTimeImmutableType` conserve les six décimales de `DATETIME(6)` sous MySQL et le texte de date sous SQLite. Il convertit les instants en UTC à l'écriture et les relit en UTC indépendamment du fuseau PHP. Il accepte `DateTimeImmutable` ou `null`, et refuse les dates SQL invalides. Les dates civiles (anniversaires) restent des `date_immutable` Doctrine ordinaires. Les autres plateformes ne sont pas déclarées prises en charge.

L'enregistrement est explicite et idempotent : `DateTimeTypes::Register(Type::getTypeRegistry())`. Le nom de mapping est `UtcDateTimeImmutableType::NAME` (`ender_datetime_immutable_utc`). Aucun type standard n'est remplacé et aucun schéma n'est modifié par l'enregistrement. Les tests couvrent fuseau de processus distinct, hiver/été, précision, valeurs nulles et conflit de registre.

Ajout local du 7 décembre 2026 pour l'intégration ORM de GsIP. Il ne constitue pas une publication d'une nouvelle alpha du framework. GsIP intègre une copie du composant issue de cette source, avec une version Composer locale et un manifeste de provenance.
