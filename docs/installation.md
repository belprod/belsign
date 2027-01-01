# Installation, mise à jour et sauvegarde

Ce guide sert à installer Belsign sur un hébergement mutualisé comme OVH, o2switch, Infomaniak, Hostinger ou IONOS, sans accès SSH. Tout se fait depuis l'espace client de l'hébergeur, un client FTP (FileZilla, par exemple) et le navigateur. Comptez une quinzaine de minutes.

Dans tout ce guide, `sign.domaine.fr` désigne l'adresse choisie pour l'application. Remplacez-la par la vôtre.

## Avant de commencer

Il vous faut :

- un hébergement avec **PHP 8.1 ou plus récent**, la version se choisit dans l'espace client ;
- l'archive `belsign-X.Y.Z.zip`, à télécharger sur la [page des versions](https://github.com/belprod/belsign/releases/latest) ;
- les accès FTP de l'hébergement.

L'application doit occuper **toute une adresse** : un sous-domaine comme `sign.domaine.fr`, ou un domaine entier. Elle ne fonctionne pas dans un sous-dossier comme `domaine.fr/sign`.

La signature hors connexion demande en plus une adresse en `https://` et l'extension PHP `openssl`, présente presque partout.

Pas besoin de créer de base de données : l'application utilise SQLite, un simple fichier créé automatiquement.

## 1. Créer le sous-domaine et le certificat SSL

Dans l'espace client de l'hébergeur :

1. Créez le sous-domaine `sign.domaine.fr` :
   - chez OVH : *Hébergements* > *Multisite* > *Ajouter un domaine ou sous-domaine* ;
   - chez o2switch : *cPanel* > *Domaines*.
2. Choisissez son **dossier racine**. Indiquez un nouveau dossier, par exemple `belsign/public`. Le dossier `belsign` recevra l'application à l'étape suivante.
3. Activez le **certificat SSL** (Let's Encrypt, gratuit) pour ce sous-domaine. L'application doit être utilisée en `https://`.

L'activation du sous-domaine et du certificat peut prendre de quelques minutes à quelques heures.

> **Si l'hébergeur ne permet pas de choisir `public/` comme racine**, faites pointer le sous-domaine sur le dossier `belsign`. Le fichier `.htaccess` fourni redirige alors automatiquement tout vers `public/`, et les dossiers sensibles restent inaccessibles.

## 2. Envoyer les fichiers

1. Décompressez `belsign-X.Y.Z.zip` sur votre ordinateur.
2. Avec le client FTP, envoyez **le contenu** du dossier `belsign-X.Y.Z` dans le dossier `belsign` du serveur, celui choisi à l'étape 1 (sans le `/public`).
3. Vérifiez que les fichiers cachés (dont le nom commence par un point, comme `.htaccess`) ont bien été envoyés. Dans FileZilla : *Serveur* > *Forcer l'affichage des fichiers cachés*.

## 3. Lancer l'installeur

Ouvrez `https://sign.domaine.fr` dans le navigateur. L'installeur s'affiche :

1. **Vérification de l'hébergement**. Corrigez les points en rouge, puis rechargez la page. Parmi les points vérifiés, l'installeur contrôle que les fichiers internes ne sont pas lisibles depuis le web :
   - pour la version de PHP, choisissez-la dans l'espace client ;
   - pour les droits d'écriture sur `config/` et `storage/`, faites un clic droit sur le dossier dans FileZilla > *Droits d'accès au fichier* > `755` ou `775`.
2. **Code d'installation** : l'installeur a créé le fichier `storage/CODE-INSTALLATION.txt`. Ouvrez-le avec le client FTP (clic droit > *Afficher/Éditer*) et recopiez le code. Il prouve que vous êtes bien le propriétaire de l'hébergement, et il est supprimé à la fin de l'installation.
3. **Paramètres** :
   - nom de l'application ;
   - email et mot de passe de l'administrateur (12 caractères minimum) ;
   - adresse d'expédition des emails ;
   - éventuellement un serveur SMTP (voir plus bas).
4. Cliquez sur **Installer**, puis connectez-vous. Si vous avez indiqué un serveur SMTP, la connexion est d'abord testée : avec un mauvais serveur, port, identifiant ou mot de passe, rien n'est installé et la page dit ce qu'il faut corriger.

Une fois l'installation terminée, l'installeur se désactive définitivement : personne ne peut le relancer.

> Si `config/.env` est un jour perdu, par exemple lors d'un transfert FTP, l'installeur refuse de s'exécuter sur une base existante. Renvoyez simplement votre copie de `config/.env`.

### Emails : SMTP ou pas ?

- **Sans SMTP**, les emails passent par la fonction d'envoi de l'hébergeur. Ça fonctionne souvent, mais ils risquent d'arriver en spam.
- **Avec SMTP (recommandé)**, créez une adresse email chez votre hébergeur (par exemple `no-reply@domaine.fr`) et reportez ses paramètres dans l'installeur. Les valeurs habituelles :

| Hébergeur | Serveur | Port | Chiffrement |
|---|---|---|---|
| OVH | `ssl0.ovh.net` | 465 | SSL |
| o2switch | `mail.domaine.fr` | 465 | SSL |
| Infomaniak | `mail.infomaniak.com` | 587 | TLS |
| IONOS | `smtp.ionos.fr` | 465 | SSL |
| Gmail / Google Workspace | `smtp.gmail.com` | 587 | TLS (mot de passe d'application) |

**Le port et le chiffrement vont ensemble** : 465 avec SSL (`SMTP_ENCRYPTION=ssl`), 587 avec TLS (`SMTP_ENCRYPTION=tls`). Mélangés, aucun email ne part.

L'adresse d'expédition doit être celle de la boîte email utilisée, ou une adresse que cette boîte a le droit d'utiliser.

Ces réglages se modifient plus tard dans `config/.env`, à éditer par FTP. **Réglages > Sauvegarde et mises à jour** signale un port et un chiffrement incompatibles.

**Les emails arrivent en spam ?** Dans la zone DNS du domaine de l'adresse d'expédition :

- **SPF** : un seul enregistrement `TXT` commençant par `v=spf1`, qui cite le fournisseur de la boîte email. Si vous en utilisez plusieurs, réunissez-les dans la même ligne ;
- **DKIM** : ajoutez les enregistrements donnés par le fournisseur de la boîte email ;
- **DMARC** : au minimum `v=DMARC1; p=none` sur `_dmarc.domaine.fr`.

La prise en compte peut demander quelques heures.

## 4. Premiers pas

1. **Double authentification** : à la première connexion, scannez le QR code avec une application d'authentification (Google Authenticator, Microsoft Authenticator, 1Password…), puis conservez les codes de secours affichés. C'est obligatoire pour les administrateurs.
2. **Réglages** (menu du profil, en haut à droite) > *Personnalisation* : nom, langue par défaut, logo, couleur d'accent.
3. **Modèles** > *Nouveau modèle* : indiquez le client et la langue du document. Le texte standard est déjà prêt : adaptez-le, ajoutez le logo du client, puis enregistrez.
4. **Utilisateurs** > *Inviter quelqu'un* : chaque personne reçoit un email pour créer son compte et choisir son mot de passe.
5. Programmez la **sauvegarde automatique** (voir ci-dessous).

L'aide intégrée, accessible par le bouton **?** du menu, détaille l'utilisation au quotidien.

Avant d'utiliser Belsign avec de vraies personnes, lisez aussi le [guide RGPD](rgpd.md) : durées de conservation, registre, contrat avec vos clients.

## Mettre à jour l'application

**En un clic (recommandé)** : **Réglages** > *Sauvegarde et mises à jour*. Quand une nouvelle version est disponible, *Mettre à jour maintenant* :
- vérifie que l'espace disque suffit, puis fait une sauvegarde complète ;
- télécharge l'archive depuis GitHub et vérifie son empreinte ;
- remplace les fichiers de l'application, sans toucher à `config/.env` ni à `storage/`.

Il faut l'extension PHP `zip` et des droits d'écriture sur les dossiers de l'application. Sinon, la page indique ce qui manque : mettez alors à jour par FTP.

**Par FTP** :

1. Faites une **sauvegarde** (voir ci-dessous).
2. Décompressez la nouvelle archive et envoyez son contenu par FTP en **écrasant** les fichiers existants. L'archive ne contient ni `config/.env` ni aucune donnée : vos réglages, documents et signatures ne sont pas touchés.
3. Ouvrez l'application : la base se met à jour automatiquement au premier chargement d'une page.

La version installée est indiquée en bas de la page **Aide**.

## Sauvegarde

Toutes les données sont dans `storage/` :

| Élément | Emplacement |
|---|---|
| Base : utilisateurs, modèles, documents, réglages | `storage/database.sqlite` |
| PDF signés | `storage/pdfs/` |
| Signatures, logos des clients, logo de l'application | `storage/uploads/` |

Gardez aussi une copie de `config/.env`, qui contient le mot de passe SMTP.

**Sauvegarde automatique (recommandée).** Dans l'espace client, rubrique *Tâches planifiées* ou *Cron*, ajoutez une tâche quotidienne, par exemple à 3 h :

```
php /home/votre-compte/belsign/scripts/backup.php
```

Sur cPanel (o2switch, par exemple), indiquez le chemin complet de PHP : `/usr/local/bin/php /home/votre-compte/belsign/scripts/backup.php`. Chez OVH, la tâche planifiée pointe directement sur le fichier `belsign/scripts/backup.php`, avec la version de PHP choisie.

Chaque exécution crée une archive datée dans `storage/backups/` et conserve les 30 plus récentes (nombre réglable dans **Réglages > Sauvegarde et mises à jour**). La base y est copiée de façon cohérente, même si quelqu'un signe au même moment.

La même tâche s'occupe aussi, chaque jour :

- d'effacer les liens de signature terminés depuis plus de 30 jours et les restes d'une mise à jour interrompue ;
- d'envoyer le rappel de conservation, s'il est activé ;
- de supprimer les documents dont la durée de conservation est passée, **si vous avez activé la suppression automatique** (**Réglages > Conservation et données personnelles**). Elle n'a lieu que si la sauvegarde a réussi.

**Chiffrer les sauvegardes (facultatif).** **Réglages > Sauvegarde et mises à jour > Chiffrer les sauvegardes** affiche un mot de passe. **Notez-le hors du serveur avant de continuer** : s'il est perdu, les sauvegardes chiffrées sont définitivement illisibles. Il est enregistré dans `config/.env` (`BACKUP_PASSWORD`). L'extension PHP `zip` est nécessaire.

**Téléchargez régulièrement `storage/backups/` sur un autre support**, au moins une fois par semaine : une sauvegarde restée sur le serveur ne protège pas d'une panne du serveur.

**Sans tâche planifiée** : **Réglages** > *Sauvegarde et mises à jour* > *Télécharger une sauvegarde* crée et télécharge une archive complète en un clic.

## Restaurer une sauvegarde

1. Décompressez l'archive. Elle contient `database.sqlite`, `pdfs/` et `uploads/`. Si son nom finit par `-chiffree.zip`, ouvrez-la avec 7-Zip (Windows) ou Keka (Mac) et le mot de passe des sauvegardes, puis décompressez `sauvegarde.zip`, qui se trouve à l'intérieur.
2. Par FTP, remplacez sur le serveur `storage/database.sqlite`, `storage/pdfs/` et `storage/uploads/` par ces éléments. Ne supprimez pas les fichiers `.htaccess` de `storage/`.
3. Ouvrez l'application. Si la sauvegarde est plus ancienne que la version installée, la base est mise à jour automatiquement.

Si un appareil garde des documents signés hors connexion, envoyez-les **avant** de restaurer : une base plus ancienne que la préparation de l'appareil ne pourrait pas les lire.

Faites un essai de restauration une première fois, sur une installation de test, pour vérifier que vos sauvegardes sont exploitables.

## Changer d'hébergeur ou de dossier

1. Envoyez d'abord les documents signés hors connexion qui attendent encore sur un appareil.
2. Téléchargez une sauvegarde depuis les réglages, et `config/.env` par FTP.
3. Sur le nouvel hébergement, créez le sous-domaine et envoyez les fichiers de la **même version**, ou d'une plus récente, **sans ouvrir la page**.
4. Envoyez `config/.env`, puis le contenu de la sauvegarde dans `storage/` (`database.sqlite`, `pdfs/`, `uploads/`). Si l'adresse du site change, modifiez `APP_URL`.
5. Ouvrez l'application, connectez-vous et ouvrez un ancien PDF pour vérifier.
6. Recréez la tâche planifiée, puis supprimez l'ancienne installation : elle contient des données personnelles.

## Réinstaller de zéro

Supprimez `config/.env` et `storage/database.sqlite` par FTP, puis ouvrez l'application : l'installeur réapparaît. **Toutes les données sont alors perdues**, sauvegardez-les avant.

## Dépannage

| Symptôme | Solution |
|---|---|
| Page blanche ou « Erreur 500 » | Vérifiez la version de PHP (8.1 ou plus) et consultez `storage/logs/app.log`. |
| L'installeur signale un dossier non accessible en écriture | Mettez les droits `755` ou `775` sur `config/` et `storage/`, sous-dossiers compris. |
| « Fichiers internes protégés » en rouge | Le serveur ignore les fichiers `.htaccess` : faites pointer le domaine sur `public/`. |
| « Code d'installation incorrect » | Recopiez le contenu exact de `storage/CODE-INSTALLATION.txt`. Le code ne tient pas compte des majuscules. |
| Toutes les pages redirigent vers `https://` | `APP_URL` est en `https://` mais le certificat SSL n'est pas actif : activez-le, ou mettez temporairement `http://` dans `config/.env`. |
| « Installée à la racine du domaine » en rouge | L'application est dans un sous-dossier : créez un sous-domaine dédié. |
| Le site affiche la liste des fichiers, ou une erreur 403 sur toutes les pages | Le fichier `.htaccess` n'a pas été envoyé : affichez les fichiers cachés dans le client FTP et renvoyez-le. |
| « Écriture impossible » ou « espace disque plein » pendant une mise à jour ou une sauvegarde | Libérez de la place : anciennes archives de `storage/backups/`, autres sites, boîtes email. Réduisez aussi le nombre de sauvegardes à conserver dans les réglages. |
| « near "INTO": syntax error » pendant une mise à jour ou une sauvegarde | Version 1.5.1 ou antérieure sur un hébergement au SQLite ancien : installez la dernière version **par FTP**, puis faites une sauvegarde. |
| L'installeur refuse le serveur d'email | Suivez le message : port et chiffrement (465 avec SSL, 587 avec TLS), identifiant (souvent l'adresse complète) ou mot de passe. Pour installer sans attendre, videz le champ *Serveur*. |
| « La suppression automatique ne fonctionne pas » | La tâche planifiée n'a pas tourné depuis 3 jours : vérifiez-la dans l'espace client de l'hébergeur. |
| Les emails n'arrivent pas | Configurez un serveur SMTP dans `config/.env`, vérifiez le port et le chiffrement, et regardez le dossier spam (voir [Emails](#emails--smtp-ou-pas-)). Le détail de l'erreur est dans `storage/logs/app.log`. Pour une invitation, le lien reste affiché à l'administrateur, qui peut le transmettre lui-même. |
| Un administrateur a perdu son téléphone et ses codes de secours | Un autre administrateur réinitialise sa double authentification depuis sa fiche (*Utilisateurs* > *Modifier*). S'il est le seul administrateur : `php scripts/reset-2fa.php son@email.fr` (accès SSH ou tâche planifiée ponctuelle). |
| Le logo ne s'enregistre pas | Image de 2 Mo maximum, au format PNG, JPEG ou WebP. |

### Vérifier que les données sont protégées

Après l'installation, ces adresses doivent afficher une erreur (403 ou 404), **jamais** un contenu :

- `https://sign.domaine.fr/config/.env`
- `https://sign.domaine.fr/storage/database.sqlite`

### Serveur Nginx (hors mutualisé)

Les fichiers `.htaccess` ne sont lus que par Apache. Avec Nginx, faites pointer `root` sur `public/` et transmettez les fichiers `.php` à PHP-FPM. Les autres dossiers ne sont alors jamais exposés :

```nginx
server {
    server_name sign.domaine.fr;
    root /var/www/belsign/public;
    index index.php;
    client_max_body_size 8M;

    location / { try_files $uri $uri/ =404; }
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
    location ~ /\. { deny all; }
}
```
