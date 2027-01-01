# Sécurité

Belsign traite des données personnelles : identité, adresse, image, signature manuscrite, et parfois des données de mineurs. Ce document décrit les protections intégrées et ce qui reste à la charge de l'exploitant.

Une revue de sécurité complète du code a été faite avant la version 1.0, puis avant la version 1.5. Ces revues sont internes au projet, pas celles d'un cabinet indépendant.

## Ce que fait l'application

### Accès

- **Connexion** :
  - mots de passe hachés avec bcrypt, 12 caractères minimum ;
  - blocage temporaire après plusieurs échecs, par compte et par adresse IP ;
  - compteurs séparés pour le mot de passe et le code à 6 chiffres ;
  - temps de réponse identique, que le compte existe ou non ;
  - email insensible à la casse.
- **Sessions** :
  - cookie `HttpOnly`, `SameSite=Strict`, `Secure` et préfixé `__Host-` en HTTPS ;
  - mode strict, identifiant renouvelé à la connexion ;
  - expiration après une heure d'inactivité (`SESSION_LIFETIME`) ;
  - fichiers de session rangés dans `storage/sessions/`, pas dans le dossier temporaire partagé de l'hébergement.
- **Double authentification obligatoire pour les administrateurs** :
  - code TOTP à 6 chiffres (RFC 6238), configuré par QR code à la première connexion ;
  - un code déjà utilisé ne peut pas être rejoué ;
  - 8 codes de secours à usage unique, stockés sous forme d'empreinte ;
  - tant que le second facteur n'est pas fourni, aucune page n'est accessible.
- **Invitations et réinitialisations** :
  - liens à usage unique et durée limitée (7 jours pour une invitation, 1 heure pour une réinitialisation) ;
  - seule l'empreinte SHA-256 du jeton est stockée ;
  - un administrateur ne connaît jamais le mot de passe des autres comptes ;
  - la demande de réinitialisation donne la même réponse que l'adresse existe ou non, et le nombre de demandes est limité. L'email part après l'affichage de la page si l'hébergement le permet (PHP-FPM) ; sinon, la réponse peut être un peu plus longue quand le compte existe.
- **Fermeture des sessions** : désactiver un compte ou changer son mot de passe ferme immédiatement ses autres sessions.
- **Rôles vérifiés côté serveur sur chaque page** :
  - un utilisateur n'accède qu'aux documents qu'il a créés ;
  - les pages d'administration sont réservées aux administrateurs ;
  - un administrateur ne peut ni rétrograder ni désactiver son propre compte.
- **Protection CSRF** : chaque action qui modifie quelque chose exige un jeton propre à la session.

### Signature sans compte

- **Lien envoyé par email** :
  - jeton aléatoire dont seule l'empreinte est stockée, valable 7 jours, pour un seul document, annulable ;
  - code à 6 chiffres envoyé à la même adresse, valable 15 minutes, 5 essais par code et 5 envois par lien ;
  - sans le code, ni les informations ni le PDF ne sont accessibles, et l'adresse affichée est en partie masquée ;
  - l'accès se referme après une heure sans activité.
- **QR code de tournage** :
  - valable le jour choisi, 500 signatures au plus, arrêt possible à tout moment ;
  - 60 saisies au plus par quart d'heure depuis une même connexion internet ;
  - 5 copies par email au plus vers une même adresse, sans aucun texte saisi dans le message ;
  - un nom ne peut pas contenir de lien ;
  - chaque personne ne voit que son propre document ;
  - chaque signature est marquée *À vérifier* jusqu'au contrôle de l'équipe.
- **Ce que cela prouve** : un code prouve l'accès à une adresse email, pas une identité. Le mode de signature est inscrit dans le PDF.

### Signature hors connexion

- Chaque document est chiffré dès la signature (AES-256-GCM, clé protégée par RSA 3072 bits). L'appareil n'a pas de quoi le relire : seul le serveur a la clé, conservée dans la base.
- Le navigateur garde la page et le texte des modèles, sans aucune information sur les personnes.
- À l'envoi, il faut être connecté. Le serveur contrôle à nouveau toutes les informations et refait le PDF à partir de son propre exemplaire du texte.
- Un document envoyé deux fois n'est enregistré qu'une fois.
- L'heure de signature est celle de l'appareil.

### Sauvegardes chiffrées (facultatif)

- Archive ZIP AES-256, noms de fichiers compris, avec un mot de passe généré par l'application.
- La première archive est relue entièrement avant d'annoncer que le chiffrement est actif.
- Si le chiffrement devient impossible, la sauvegarde échoue : elle n'est jamais faite en clair à la place.
- Les fichiers temporaires sont effacés même si la sauvegarde est interrompue.
- Le mot de passe est dans `config/.env` : le chiffrement protège les copies, pas un serveur déjà piraté.

### Intégrité des documents signés

- **Document figé à la validation** :
  - le PDF est généré une seule fois et ne l'est plus jamais ensuite, même si le modèle change ;
  - les signatures ne peuvent plus être modifiées ;
  - un second clic sur « Valider » n'a aucun effet, et les emails ne partent qu'une fois.
- **Empreinte** : l'empreinte SHA-256 de chaque PDF est enregistrée en base (`documents.pdf_sha256`), avec l'heure de validation (`validated_at`). Elle permet de prouver qu'un fichier n'a pas été modifié.
- **Contrôle des signatures** : la taille et le format PNG sont vérifiés, puis l'image est ré-encodée avant d'être enregistrée.

### Contenus et fichiers

- **Modèles** : le texte est filtré par liste blanche à l'enregistrement et à l'affichage. Seules la mise en forme de l'éditeur et les champs du catalogue sont conservés : ni script, ni attribut d'événement, ni lien `javascript:`, ni style.
- **PDF** : Dompdf est configuré sans ressources distantes, sans JavaScript et sans PHP, et confiné à son dossier.
- **Images envoyées** (logos, icône) :
  - PNG, JPEG ou WebP, 2 Mo maximum ;
  - toujours décodées puis ré-encodées en PNG ;
  - le SVG est refusé.
- **Champs saisis** :
  - dates vérifiées côté serveur ;
  - longueur limitée, une seule ligne, caractères invisibles retirés ;
  - valeurs insérées dans le document comme du texte, jamais comme du HTML.
- **Fichiers** : les noms de fichiers ne contiennent que des caractères sûrs, et les chemins sont vérifiés avant écriture et lecture.

### Navigateur et serveur

- **En-têtes de sécurité** envoyés par PHP, donc même sans `mod_headers` :
  - `Content-Security-Policy` stricte : scripts de l'application uniquement, avec un jeton unique par page ;
  - `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` ;
  - `Strict-Transport-Security` en HTTPS.
- **Redirection HTTPS** : en production, si `APP_URL` commence par `https://`, toute requête en HTTP est redirigée vers HTTPS.
- **Fichiers non exposés** :
  - seul `public/` est exposé ;
  - si le domaine pointe sur le dossier de l'application, le `.htaccess` redirige tout vers `public/` ;
  - chaque dossier sensible (`config/`, `src/`, `storage/`, `vendor/`, `scripts/`) interdit en plus tout accès direct.
- **Erreurs** : elles ne sont jamais affichées en production. Elles sont écrites dans `storage/logs/app.log`.
- **Version** : ni la version de PHP ni celle de l'application ne sont exposées publiquement.

### Suppression automatique (facultative)

- Désactivée par défaut, limitée aux documents signés dont la durée de conservation est passée.
- Jamais sans une sauvegarde réussie le même jour, ni pour un document gelé.
- Chaque document est relu juste avant d'être supprimé. Si une copie par email est demandée et ne part pas, il est gardé.
- Chaque suppression est inscrite au journal, sans nom.

### Mises à jour en un clic

- Téléchargement uniquement depuis les versions du dépôt officiel, en HTTPS.
- Empreinte SHA-256 de l'archive vérifiée, puis contenu contrôlé avant tout remplacement.
- Sauvegarde complète faite automatiquement avant tout téléchargement, après vérification de l'espace disque.
- En cas d'échec, les anciens fichiers sont remis en place.
- `config/.env` et `storage/` ne sont jamais modifiés.
- Action réservée aux administrateurs, donc protégée par la double authentification.

### Installeur

- **Code d'installation** : il faut saisir le code du fichier `storage/CODE-INSTALLATION.txt`, lisible uniquement par FTP. Personne ne peut donc installer l'application à votre place.
- **Désactivation** : l'installeur se désactive définitivement après l'installation. Il refuse aussi de s'exécuter si une base contenant des comptes existe déjà, par exemple si `config/.env` a été perdu.
- **Tout ou rien** : la base, le compte administrateur et la configuration sont créés en une seule fois ; en cas d'échec, rien n'est conservé.
- **Serveur d'email** : la connexion n'est testée qu'une fois le code d'installation validé. Le mot de passe n'apparaît jamais dans le journal.
- **Hébergement** : l'installeur vérifie que les fichiers internes ne sont pas lisibles depuis le web.

## Ce qui reste à votre charge

1. **HTTPS obligatoire** : activez le certificat SSL et indiquez une adresse en `https://` dans l'installeur.
2. **Sauvegardes** : programmez `scripts/backup.php` et copiez régulièrement les archives **hors du serveur**. Elles contiennent des données personnelles : activez le chiffrement dans **Réglages > Sauvegarde et mises à jour**, ou stockez-les sur un support chiffré.
3. **Comptes** :
   - un compte par personne, jamais de compte partagé ;
   - désactivez les comptes des personnes qui partent ;
   - réservez le rôle administrateur au strict nécessaire.
4. **Mises à jour** : installez les nouvelles versions, qui contiennent les correctifs de sécurité. Gardez aussi PHP à jour (version maintenue) dans l'espace client.
5. **Vérification après installation** : `https://sign.domaine.fr/config/.env` et `https://sign.domaine.fr/storage/database.sqlite` doivent renvoyer une erreur.
6. **RGPD** :
   - informez les personnes ; le message affiché avant chaque document sert à ça ;
   - vérifiez la durée de conservation dans les réglages et consultez la page *Conservation* au moins une fois par an ;
   - tenez votre registre des traitements : un modèle est fourni dans le [guide RGPD](rgpd.md).

## Signaler une faille

Signalez-la en privé depuis l'onglet *Security* du dépôt GitHub (*Report a vulnerability*), en décrivant le problème et la façon de le reproduire. Ne la publiez pas avant sa correction.
