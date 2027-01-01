# Développer Belsign

Les corrections et idées sont les bienvenues : ouvrez un ticket avant un changement important. Pour une faille de sécurité, suivez [SECURITY.md](SECURITY.md).

## Installation de développement

```bash
composer install
php scripts/migrate.php
php scripts/create-admin.php admin@exemple.fr un-mot-de-passe
php -S localhost:8000 -t public
```

Pour le développement, copiez d'abord `config/.env.example` vers `config/.env` en gardant `APP_ENV=local`, sinon l'installeur s'ouvrira. Avec `MAIL_DRIVER=log`, les emails (invitations, réinitialisations) sont écrits dans `storage/logs/mail.log` au lieu d'être envoyés.

## Traductions

Le texte français du code sert de clé : `t('Se connecter')`. Les traductions anglaises sont dans `lang/en.php`, et l'aide dans `templates/aide.fr.php` et `templates/aide.en.php`. Après toute modification de texte, lancez :

```bash
php scripts/i18n-check.php
```

Le script liste les textes sans traduction et les traductions devenues inutiles.

## Import d'un PDF

L'import d'un PDF comme modèle se fait dans le navigateur (`public/assets/js/pdf-import.js`, avec PDF.js). Après toute modification, lancez les tests de conversion :

```bash
node --test tests/*.test.mjs
```

## Règles pour toute nouvelle page

La sécurité est décrite dans [docs/securite.md](docs/securite.md). Toute page ajoutée doit :
- passer par `Auth::requireLogin()` ou `requireRole()` ;
- vérifier le jeton CSRF sur chaque POST ;
- échapper les sorties avec `e()` ;
- donner `nonce="<?= e(csp_nonce()) ?>"` à chaque `<script>` en ligne ;
- passer tout texte affiché par `t()`.

## Construire l'archive de distribution

```bash
bash scripts/build-dist.sh
```

Le script produit `dist/belsign-X.Y.Z.zip` et son empreinte SHA-256, à partir du **dernier commit**. Il installe les dépendances de production, puis retire tout ce qui ne sert pas en production : polices PDF inutilisées, documentation et tests des dépendances.

## Publier une version (mainteneurs)

1. Mettez à jour `VERSION` et `CHANGELOG.md`.
2. Si le schéma de la base change, modifiez `src/schema.sql` ou `src/Migrator.php`, puis incrémentez `Migrator::SCHEMA_VERSION`. Les installations existantes se mettent à jour d'elles-mêmes au premier chargement d'une page.
3. Commitez, puis lancez `bash scripts/publier-version.sh` : le script construit l'archive, crée le tag et, après confirmation, publie la version sur GitHub. Elle est alors proposée dans le back-office des installations existantes.

## Structure

```
config/      configuration (.env créé par l'installeur, jamais versionné)
public/      seul dossier exposé au web : pages, installeur, CSS, Quill
  admin/     pages réservées aux administrateurs
  app/       parcours de signature
src/         code PHP (namespace Belsign\), schéma SQL, migrations
scripts/     outils en ligne de commande : migration, admin, sauvegarde, dist
storage/     données : base SQLite, PDF, signatures, logos, journaux, sauvegardes
docs/        documentation
```

Points d'architecture :

- **Base** : SQLite, un seul fichier, `storage/database.sqlite`.
- **Contenu des modèles** : du HTML produit par l'éditeur Quill. Il est converti en document final par `ContentRenderer`, puis en PDF par `DocumentPresenter` avec Dompdf.
- **Champs disponibles** : un catalogue fixe, `FieldCatalog`. Le formulaire de saisie d'un modèle est déduit des champs insérés dans son texte et de ses options.
- **Formulaire de saisie** : `DocumentForm` lit, contrôle et enregistre les informations pour les quatre façons de signer (sur place, lien, QR code, hors connexion). Toute nouvelle règle s'y ajoute.
- **Signature sans compte** : `SigningLinks` et `public/signer.php`.
- **Hors connexion** : le document est affiché deux fois, par le navigateur (`public/assets/js/`) puis par le serveur, qui refait le PDF. Les deux rendus doivent rester identiques, et `Offline::receive` ne doit jamais refuser un document déjà signé à cause d'une nouvelle règle.
- **Emails** : `Mailer` reçoit le texte, `EmailLayout` en déduit la version HTML.
- **Historique** : les filtres passent par `DocumentRepository::filters`, utilisé aussi par l'export et les actions groupées.
- **Conservation** : `Retention` calcule les échéances. `AutoDelete`, désactivé par défaut, est lancé par `scripts/backup.php` après la sauvegarde.
- **Modèles supprimés** : un modèle déjà utilisé garde sa ligne dans la base (`models.deleted_at`), car ses documents et les appareils hors connexion en dépendent. Les listes passent par `ModelRepository::all` et `active`, qui l'ignorent.
- **Mises à jour de la base** : `Migrator`, déclenché automatiquement quand `SCHEMA_VERSION` augmente.
