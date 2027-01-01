# Changelog

Les changements notables de chaque version. Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), numérotation [SemVer](https://semver.org/lang/fr/).

## [1.5.2] — 2027-01-01

### Corrigé

- **Sauvegarde et mise à jour en un clic** : elles échouaient avec « near "INTO": syntax error » sur les hébergements dont la version de SQLite est antérieure à 3.27. Sur ces hébergements, aucune sauvegarde n'était faite. Installez cette version par FTP, en écrasant les fichiers ; les suivantes s'installeront en un clic.

## [1.5.1] — 2027-01-01

### Nouveautés

- **Supprimer un modèle** : en bas du panneau de droite de l'éditeur. Ses documents restent dans l'historique, ses liens et QR codes encore ouverts sont annulés.
- **Suppression automatique** des documents dont la durée de conservation est passée : une option, désactivée par défaut, dans Réglages > Conservation. Elle demande la tâche planifiée des sauvegardes.
- **Copie avant suppression** : en option, les PDF arrivent par email juste avant d'être supprimés. Si l'email ne part pas, rien n'est supprimé.
- **Installeur** : la connexion au serveur d'email est testée, et l'installation refusée si le serveur, l'identifiant ou le mot de passe ne sont pas bons. Le port et le chiffrement se règlent ensemble.

### Modifié

- **Menu réorganisé** : Tableau de bord, Faire signer, Historique, Modèles, Utilisateurs. L'aide est un bouton « ? » à côté de la langue ; Mon compte, Réglages et Déconnexion sont dans le menu du profil, à droite.
- **Double authentification** : le compte s'appelle « belsign - nom de l'application » dans l'application du téléphone. Seuls les nouveaux QR codes sont concernés.
- Sur téléphone, « Envoyer un lien », « QR code » et « Hors connexion » tiennent sur une seule ligne.
- **Mise à jour en un clic** : l'espace disque est vérifié et la sauvegarde faite avant le téléchargement. Les restes d'une mise à jour interrompue sont effacés.

### Corrigé

- Barre de défilement inutile sur les onglets des réglages et de l'historique.
- Espace disque plein : un message clair remplace l'erreur technique.
- Port et chiffrement SMTP incompatibles : signalés dans les réglages.
- Faute de français dans l'email d'invitation.

## [1.5.0] — 2027-01-01

### Nouveautés

- **Relancer une signature à distance** : un clic envoie un nouveau lien de 7 jours, même si le premier a expiré. L'ancien ne fonctionne plus.
- **Signatures à vérifier** : le tableau de bord signale les signatures par QR code pas encore contrôlées, et l'historique permet de n'afficher qu'elles.
- **Petit texte en italique** dans l'éditeur, bouton « petit » : pratique pour le paragraphe « Données personnelles », qui l'utilise par défaut dans les nouveaux modèles.
- **QR code de tournage** : un clic supprime les saisies jamais signées.

### Modifié

- Le lieu est obligatoire quand le texte du modèle le contient : plus de « Fait à : » vide.
- La colonne « Client » de l'historique et de l'export est remplie même si le nom du client est écrit dans le modèle.
- PDF un peu plus compact : la signature passe moins souvent seule sur une deuxième page.
- Pages plus rapides à ouvrir : fichiers compressés et gardés par le navigateur.
- Historique plus lisible : colonnes ajustées, boutons jamais coupés.

### Sécurité

Corrections issues d'un nouvel audit complet, qui n'a relevé aucun problème critique ou élevé :

- **QR code** : les saisies jamais signées ne bloquent plus le QR code et sont limitées par connexion internet. Un nom ne peut plus contenir de lien ni de retour à la ligne, et le nombre de copies envoyées à une même adresse est limité.
- **Email au signataire** : il ne reprend plus le nom saisi.
- **Connexion** : contrôle renforcé du formulaire, compteurs d'essais séparés pour le mot de passe et le code à 6 chiffres, temps de réponse identique quelle que soit la version de PHP.
- **Sauvegardes** : une sauvegarde interrompue ne laisse plus de fichier temporaire sur le serveur.
- **Signature sans compte** : l'accès se referme après une heure sans activité, comme pour les comptes.
- **Export Excel** et images de signature : contrôles renforcés.

## [1.4.0] — 2027-01-01

### Nouveautés

- **Emails mis en page** : logo, bouton, code bien visible et liste des pièces jointes. Ils reprennent le logo, le nom et la couleur choisis dans les réglages, ou ceux de Belsign. Une version texte est toujours jointe.

### Corrigé

- Mise à jour en un clic : les fichiers identiques d'une version à l'autre ne sont plus réécrits. Un fichier inchangé mais protégé ne bloque donc plus la mise à jour.
- En cas d'échec, le message indique la cause quand le serveur la donne : espace disque ou droits d'écriture.

## [1.3.0] — 2027-01-01

### Nouveautés

- **Signature à distance** : un lien personnel envoyé par email, valable 7 jours et une seule fois, ouvert avec un code envoyé à la même adresse.
- **QR code de tournage** : chacun scanne et signe sur son téléphone. Les signatures arrivent à l'écran et l'équipe vérifie chaque personne. Le QR code s'arrête le soir même.
- **Signature hors connexion** : un appareil préparé à l'avance fait signer sans réseau. Les documents y sont chiffrés, puis envoyés au retour du réseau.
- **Sauvegardes chiffrées**, au choix : archive protégée par un mot de passe (AES-256), noms de fichiers compris.
- **Rappel de conservation par email**, au choix : une fois par mois au plus, sans aucun nom.
- **Actions groupées dans l'historique** : cochez des documents, ou tous ceux trouvés par la recherche, puis téléchargez-les, envoyez-les par email à une adresse précise ou supprimez-les. Un écran de confirmation montre la liste avant toute suppression ou tout envoi.
- **Durée de conservation** : choisie à l'installation (5 ans par défaut), modifiable dans les réglages et propre à un modèle si besoin.
- **Page Conservation** : documents arrivés à échéance, commencés et jamais signés, bientôt à échéance ou gelés. Rien n'est supprimé automatiquement.
- **Fiche d'un document** : date de fin, retrait du consentement, nouvelle date de fin, gel en cas de litige.
- **Journal** des suppressions, envois, retraits et gels.
- **Information des personnes** : paragraphe « Données personnelles » dans le texte standard, à ajouter en un clic aux modèles existants. Ceux-ci ne changent pas sans votre accord.
- **Guide RGPD** : règles de conservation, modèle de fiche pour le registre et de clause pour le contrat client (`docs/rgpd.md`).

### Modifié

- Le PDF d'un document signé à distance, par QR code ou hors connexion l'indique en bas de page.
- La date de naissance est toujours demandée pour une personne mineure : elle sert à calculer la durée de conservation.
- 30 jours après la signature, seuls les administrateurs peuvent ouvrir un document.
- Export : fin de l'autorisation, date de conservation, retrait et gel ajoutés au tableau.
- La recherche par client trouve aussi le client indiqué dans le nom du modèle.

### Corrigé

- Mise à jour interrompue, par exemple pendant un envoi par FTP : la base est remise dans son état précédent et la mise à jour reprend au chargement suivant.

### À faire après la mise à jour

- Ouvrez **Historique > Conservation** : les modèles dont la durée d'autorisation n'a pas été reconnue y sont listés.

## [1.2.0] — 2027-01-01

### Nouveautés

- **Importer le PDF du client comme modèle** : nouveau point de départ à la création d'un modèle.
  - Le texte, les titres, les listes et le logo sont repris, et les champs et signatures reconnus sont placés automatiquement.
  - Le PDF d'origine s'affiche à côté du résultat, avec la liste des points à vérifier.
  - Sont signalés à l'écran : les zones à remplir non reconnues, les mots déjà inscrits sur les pointillés, une date ou un lieu demandés à plusieurs endroits, et la partie réservée aux mineurs.
  - La lecture se fait dans le navigateur : le PDF n'est envoyé nulle part.
  - Les documents scannés, qui ne contiennent pas de texte, ne sont pas pris en charge.
- **Lire avant de signer** : le document complet s'affiche avant les cadres de signature. Son texte est figé à ce moment-là, même si le modèle est modifié ensuite.
- **Menu masqué pendant la signature** : la personne qui signe ne voit plus les liens vers l'historique et les réglages.
- **Contrôle de l'âge** : si la date de naissance est demandée, une personne mineure ne peut plus signer sans représentant légal.
- **Historique** : suppression définitive d'un document, renvoi d'une copie email en échec, pages de 50 documents, recherche sans tenir compte des accents.
- **Documents à reprendre** : chaque utilisateur retrouve ses documents commencés sous la liste des modèles.
- **Sauvegardes** : espace occupé affiché, nombre d'archives à conserver réglable.

### Corrigé

- Signature déformée sur téléphone.
- Une signature oubliée n'efface plus les autres.
- Session expirée pendant une saisie : la page reste en place et rien n'est perdu.
- Documents introuvables après un changement de dossier ou d'hébergeur.
- Validation interrompue : le document peut de nouveau être validé.
- Serveur d'email muet : attente limitée à quelques secondes au lieu de plusieurs minutes.
- Sauvegarde incomplète : elle est signalée et bloque la mise à jour. Si le remplacement des fichiers échoue, la version précédente est remise en place.
- Connexion bloquée après trop d'essais : le message l'indique clairement.
- Mot de passe SMTP commençant ou finissant par un guillemet.
- Erreur imprévue : message clair au lieu d'une page blanche.
- Accessibilité : contrastes, tailles des boutons sur écran tactile, libellés manquants.

### Sécurité

- Export : un texte saisi ne peut plus être exécuté comme une formule par Excel.

## [1.1.1] — 2027-01-01

### Nouveautés

- **Nouvelle version signalée sur le tableau de bord** : un lien mène directement à la mise à jour en un clic (Réglages > Sauvegarde et mises à jour).
- **Le code source est public** sur [GitHub](https://github.com/belprod/belsign).

### Sécurité

- Mise à jour de deux bibliothèques embarquées qui faisaient l'objet d'avis de sécurité : PHPMailer 7.5.3 (envoi des emails) et html5-php 2.15.1 (génération des PDF).

### Corrigé

- Export groupé : plus d'avertissements dans le journal d'erreurs avec PHP 8.4 et plus récent.
- Vérification des mises à jour : si GitHub est injoignable, les pages ne restent plus en attente à chaque affichage.
- Signatures, logos et mises à jour : retrait de fonctions dépréciées par PHP 8.5.
- Mise à jour en un clic sur les hébergements sans l'extension curl : la réponse de GitHub est maintenant correctement reconnue.

## [1.1.0] — 2026-11-16

### Nouveautés

- **Bilingue français / anglais** : toute l'interface, installeur compris. Chacun choisit sa langue (sélecteur FR / EN, mémorisé sur le compte). La langue par défaut se règle dans l'installeur et dans les réglages. Les emails partent dans la langue du destinataire.
- **Texte standard en anglais** : à la création d'un modèle, on choisit la langue du document.
- **Double authentification obligatoire pour les administrateurs** :
  - code à 6 chiffres d'une application (Google Authenticator, 1Password…), configurée par QR code à la première connexion ;
  - codes de secours à usage unique ;
  - réinitialisation possible par un autre administrateur ou par `scripts/reset-2fa.php`.
- **Invitations par email** : l'administrateur invite un utilisateur ou un administrateur, qui crée lui-même son compte et son mot de passe. Le lien reste affiché à l'administrateur si l'email n'arrive pas.
- **Mot de passe oublié** : lien de réinitialisation par email, valable 1 heure.
- **Mon compte** : changer son mot de passe et sa langue, régénérer ses codes de secours.
- **Pré-remplissage** : le client, le lieu, la date et le support du document précédent sont repris pendant la session de tournage, et la date du jour est proposée par défaut.
- **Export groupé** depuis l'historique : ZIP des PDF et tableau récapitulatif ouvrable dans Excel.
- **Téléchargement d'une sauvegarde** complète en un clic (Réglages > Sauvegarde et mises à jour).
- **Mise à jour en un clic** depuis les versions publiées sur GitHub :
  - empreinte SHA-256 vérifiée et contenu de l'archive contrôlé ;
  - sauvegarde automatique juste avant ;
  - `config/.env` et `storage/` ne sont jamais touchés.

### Modifié

- L'administrateur ne choisit plus le mot de passe des autres comptes : il les invite, ou leur envoie un lien de réinitialisation.
- Le menu est réorganisé : « Personnalisation » et la nouvelle page système sont regroupées dans « Réglages », et « Mon compte » remplace l'affichage de l'email.
- Mode `MAIL_DRIVER=log` pour le développement : les emails sont écrits dans `storage/logs/mail.log` au lieu d'être envoyés.

### Mise à jour depuis la 1.0.x

Envoyez les fichiers par FTP, comme d'habitude : la base se met à jour toute seule. Le menu Réglages proposera ensuite les mises à jour suivantes en un clic. **À la prochaine connexion, chaque administrateur configure sa double authentification** : gardez votre téléphone à portée de main.

## [1.0.2] — 2026-11-15

### Corrigé

- Quand le domaine pointe sur le dossier de l'application (et non sur `public/`), comme souvent chez IONOS :
  - erreur 500 sur toutes les pages : la redirection vers `public/` précise désormais sa base (`RewriteBase /`) et ne peut plus boucler ;
  - boucle de redirection vers l'installeur (« trop de redirections ») : l'installeur est maintenant reconnu quel que soit le chemin de redirection.

## [1.0.1] — 2026-11-15

### Corrigé

- Erreur 500 sur toutes les pages chez les hébergeurs qui interdisent la directive `Options` dans les fichiers `.htaccess` (notamment IONOS). Les dossiers sans page d'index contiennent désormais un fichier `index.html` vide, pour qu'aucun dossier ne soit jamais listé.

## [1.0.0] — 2026-11-15

Première version publique de Belsign, publiée sous licence MIT.

### Signature de documents

- Parcours en 4 étapes : choix du modèle, message d'information, saisie, signature manuscrite, puis relecture et validation.
- PDF généré à la validation, nommé `AAAA-MM-JJ_Client_Nom_Prénom.pdf` pour un tri chronologique de A à Z.
- Dates affichées au format JJ/MM/AAAA.
- Personnes mineures : case dédiée, champs et signatures des représentants légaux. La signature du second représentant n'est demandée que s'il a été saisi.
- Copie PDF par email, réglable pour chaque modèle : à la personne qui signe, dont l'email est alors demandé automatiquement, et/ou à l'utilisateur qui fait remplir la fiche.

### Modèles

- Éditeur de modèles pensé pour l'ordinateur : le document est présenté comme une page A4, avec un panneau latéral pour insérer champs et signatures en un clic.
- Un nouveau modèle part toujours d'un texte standard de consentement au droit à l'image, ou de la copie d'un modèle existant.
- Interrupteur « Personnes mineures » pour chaque modèle. Les passages réservés aux mineurs restent dans le texte, grisés, quand l'option est désactivée.
- Zones de signature retirables depuis le panneau.
- Logo du client, avec taille et position réglables.
- Aperçu avec des données fictives, même avant d'enregistrer.
- Enregistrement avec Cmd/Ctrl+S et alerte en cas de modifications non enregistrées.

### Administration

- Tableau de bord : documents signés ce mois-ci, documents à finaliser, modèles proposés, copies email en échec, graphiques par mois et par client, derniers documents.
- Historique des documents avec recherche par client, nom, prénom et date.
- Gestion des utilisateurs, avec les rôles administrateur et utilisateur.
- Personnalisation : nom de l'application, logo, icône d'onglet et couleur d'accent.
- Aide intégrée.

### Installation et exploitation

- Installeur dans le navigateur pour hébergement mutualisé : vérification de l'hébergement, création de la base et du premier administrateur. Il est protégé par un code d'installation et se désactive une fois l'installation terminée.
- Mises à jour sans SSH : la base se met à niveau automatiquement au premier chargement d'une page.
- Fonctionne avec le domaine pointé sur `public/` ou sur le dossier de l'application, grâce à la redirection par `.htaccess`.
- Sauvegarde complète (base, PDF, signatures, logos) par `scripts/backup.php`, à programmer en tâche planifiée.
- Archive de distribution allégée, d'environ 3 Mo.

### Sécurité

Audit complet avant la mise en production. Les failles corrigées :

- **Élevée** :
  - une date piégée permettait d'écrire le PDF hors de son dossier. Les dates sont désormais vérifiées et les chemins contrôlés ;
  - un document validé pouvait encore être modifié : signatures remplacées, PDF régénéré à chaque téléchargement, emails renvoyés. Il est désormais figé, et son empreinte SHA-256 est enregistrée.
- **Moyenne** :
  - le HTML des modèles est filtré par liste blanche, à l'enregistrement et à l'affichage ;
  - JavaScript est désactivé dans Dompdf ;
  - l'installeur demande un code lu par FTP, et refuse de s'exécuter si une base existe déjà ;
  - le blocage des connexions se fait par compte et par adresse IP, avec un temps de réponse constant ;
  - des en-têtes de sécurité sont envoyés par PHP, dont une CSP avec jeton unique par page, et le HTTPS est imposé en production ;
  - les sessions sont durcies : mode strict, dossier privé, expiration après inactivité, fermeture des sessions au changement de mot de passe.
- **Faible** :
  - les signatures sont vérifiées et ré-encodées ;
  - les logos des modèles sont ré-encodés en PNG ;
  - les mots de passe font 12 caractères minimum partout ;
  - les erreurs de l'installeur ne sont plus affichées en détail ;
  - `X-Powered-By` est retiré ;
  - les scripts en ligne de commande vérifient leur contexte d'exécution avant tout chargement ;
  - les emails sont comparés sans tenir compte de la casse.

### Interface

- Design sobre, pensé d'abord pour le mobile. Les tableaux deviennent des fiches sur téléphone.
- Menu burger sur mobile et tablette.
