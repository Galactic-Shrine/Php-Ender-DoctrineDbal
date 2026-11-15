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
