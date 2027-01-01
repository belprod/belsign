<h1 align="center">
  <img src="docs/images/belsign.svg" width="260" alt="belsign.">
</h1>

<p align="center">
  <strong>Les autorisations de droit à l'image, signées sur tablette en deux minutes.</strong><br>
  Open source · Auto-hébergé · Hébergement mutualisé · Licence MIT
</p>

<p align="center">
  <a href="https://github.com/belprod/belsign/releases/latest"><img src="https://img.shields.io/github/v/release/belprod/belsign?label=version&color=e85360" alt="Dernière version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/licence-MIT-e85360" alt="Licence MIT"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777bb4" alt="PHP 8.1+">
</p>

<p align="center">
  <a href="https://github.com/belprod/belsign/releases/latest"><strong>Télécharger</strong></a> ·
  <a href="docs/installation.md"><strong>Installer</strong></a> ·
  <a href="docs/rgpd.md"><strong>RGPD</strong></a> ·
  <a href="#questions-fréquentes"><strong>Questions</strong></a> ·
  <a href="CHANGELOG.md"><strong>Nouveautés</strong></a>
</p>

<p align="center">
  <img src="docs/images/tableau-de-bord.webp" alt="Tableau de bord de Belsign" width="900">
</p>

---

Belsign remplace les formulaires papier d'autorisation de droit à l'image, sur les tournages comme lors des séances photo :

1. **Choisir le modèle** du client ou de la production.
2. **Remplir** les informations de la personne.
3. **Signer au doigt** sur la tablette, avec les représentants légaux s'il s'agit d'un mineur.
4. **Le PDF est prêt** : daté, classé, archivé et envoyé par email si vous le souhaitez.

> **Pour installer Belsign**, téléchargez l'archive prête à l'emploi attachée à chaque [version](https://github.com/belprod/belsign/releases), dépendances comprises. Ce dépôt contient le code source.

<details>
<summary><strong>In English</strong></summary>

Belsign is a free, self-hosted app to collect image-rights releases (photo and video consent forms). People sign on a tablet, from an emailed link, by scanning a QR code on set, or offline. Each release becomes a dated, fingerprinted PDF. It runs on ordinary shared PHP hosting, with no database server to set up. The interface and the standard release text are available in French and English; the documentation is in French.

</details>

## Pourquoi Belsign

- **Rien ne se perd.** Chaque autorisation est retrouvée en quelques secondes, par client, nom ou date.
- **Vos données restent chez vous.** L'application est sur votre hébergement : pas de compte à créer ailleurs, pas de service tiers, pas de statistiques envoyées.
- **Pas d'abonnement.** Utilisateurs, documents et modèles sont illimités.
- **Rien à installer sur la tablette.** Un navigateur suffit, sur iPad, Android ou ordinateur.

## Fonctionnalités

| | |
|---|---|
| ✍️ **Signature manuscrite** | Au doigt, au stylet ou à la souris, pensée pour la tablette et le téléphone. |
| 👨‍👩‍👧 **Personnes mineures** | Une case suffit : les représentants légaux sont demandés et signent à leur tour. |
| 🔗 **À distance ou par QR code** | Un lien envoyé par email, ou un QR code que chacun scanne sur le tournage. |
| 📶 **Hors connexion** | Un appareil préparé à l'avance fait signer sans réseau et envoie les documents ensuite. |
| 📥 **Import de PDF** | L'autorisation fournie par un client devient un modèle : texte, champs et signatures sont repris, à relire. |
| 📄 **PDF classés par date** | Nommés `AAAA-MM-JJ_Client_Nom_Prénom.pdf` ; figés à la signature, avec empreinte SHA-256. |
| ✉️ **Copie par email** | À la personne qui signe, à l'utilisateur qui fait remplir la fiche, ou aux deux. Emails à vos couleurs. |
| 📝 **Éditeur de modèles** | On part d'un texte de consentement standard ; champs et signatures s'insèrent en un clic. |
| 📊 **Tableau de bord** | Documents signés par mois et par client, documents à finaliser, signatures à vérifier. |
| ☑️ **Historique et actions groupées** | Rechercher, télécharger, envoyer par email ou supprimer plusieurs documents à la fois. Export ZIP avec tableau Excel. |
| 🗂️ **Conservation et RGPD** | Durée réglable par client, documents arrivés à échéance signalés. Suppression à la main, ou automatique avec copie par email si vous l'activez. [Guide](docs/rgpd.md). |
| 🔐 **Sauvegardes** | En un clic ou chaque nuit, chiffrées par mot de passe si vous le souhaitez. |
| 🌍 **Français et anglais** | Interface et texte standard dans les deux langues. |
| 🎨 **Personnalisation** | Nom, logo, icône d'onglet et couleur d'accent. |
| 👥 **Équipe illimitée** | Rôles administrateur et utilisateur, sans limite de comptes ni de documents. |

<p align="center">
  <img src="docs/images/editeur.webp" alt="Éditeur de modèles" width="900">
</p>

## Quatre façons de signer

<p align="center">
  <img src="docs/images/signature-tablette.webp" alt="Signature au doigt sur tablette" width="620">
</p>

| | Pour qui | Comment |
|---|---|---|
| **Sur place** | Une personne devant vous | Elle signe sur votre tablette ou votre téléphone. |
| **Lien par email** | Une personne absente | Elle reçoit un lien et un code, puis signe chez elle. Relance en un clic. |
| **QR code** | Un groupe, un plateau | Chacun scanne et signe sur son téléphone. L'équipe vérifie les noms. |
| **Hors connexion** | Un lieu sans réseau | L'appareil préparé à l'avance garde les documents chiffrés, puis les envoie. |

<p align="center">
  <img src="docs/images/tournage.webp" alt="QR code de tournage, avec les signatures reçues" width="900">
</p>

<p align="center">
  <img src="docs/images/emails.webp" alt="Emails envoyés par Belsign : lien de signature et code" width="900">
</p>

## Ce que contient le PDF

- le texte du modèle, tel que la personne l'a lu, avec ses informations et le logo du client ;
- les signatures manuscrites, avec celles des représentants légaux pour un mineur ;
- le mode de signature quand elle n'a pas lieu sur place : lien et adresse email, QR code ou hors connexion.

Le PDF est créé une seule fois, à la validation. Modifier ou supprimer le modèle ne le change jamais, et son empreinte SHA-256 permet de prouver qu'il n'a pas été retouché.

## Télécharger

Rendez-vous sur la **[page de la dernière version](https://github.com/belprod/belsign/releases/latest)** et téléchargez `belsign-X.Y.Z.zip`. L'empreinte SHA-256 de l'archive est publiée à côté, dans `belsign-X.Y.Z.zip.sha256`.

## Installer

Configuration requise :

- PHP 8.1 ou plus, avec les extensions `pdo_sqlite`, `mbstring`, `intl`, `gd`, `fileinfo` et `dom` ;
- en option, `openssl` (signature hors connexion) et `zip` (export, sauvegardes chiffrées et mise à jour en un clic), présentes presque partout ;
- Apache avec `.htaccess`, ce qui est le cas de la quasi-totalité des hébergements mutualisés ;
- un sous-domaine dédié avec certificat SSL.

Aucune base de données à créer : Belsign utilise SQLite.

1. Créez un sous-domaine (par exemple `sign.votre-domaine.fr`) pointé sur le dossier `public/`, et activez le SSL.
2. Décompressez l'archive et envoyez son contenu par FTP.
3. Ouvrez l'adresse dans le navigateur : l'installeur vérifie l'hébergement, teste votre serveur d'email et crée votre compte administrateur.
4. Programmez la tâche planifiée `scripts/backup.php`, une fois par jour : sauvegarde, rappels et suppression automatique en dépendent.

Le guide complet, avec la mise à jour, la sauvegarde, la restauration et le dépannage, est dans **[docs/installation.md](docs/installation.md)**.

## Mettre à jour

Depuis le back-office : le tableau de bord signale les nouvelles versions, et **Réglages > Sauvegarde et mises à jour** les installe en un clic. L'espace disque est vérifié et une sauvegarde complète est faite avant.

Par FTP : envoyez la nouvelle archive en écrasant les fichiers. Dans les deux cas, vos données et votre configuration ne sont pas touchées, et la base se met à jour automatiquement.

## Questions fréquentes

**La signature a-t-elle une valeur juridique ?**
C'est une signature électronique simple. Belsign garde le texte signé, la date et l'empreinte du PDF, et vérifie l'adresse email pour les liens envoyés. Il ne vérifie pas l'identité de la personne : faites valider votre usage et vos textes par un avocat.

**Quels hébergements conviennent ?**
Un hébergement mutualisé classique avec PHP 8.1 ou plus : OVH, o2switch, Infomaniak, Hostinger, IONOS… Un serveur Nginx convient aussi, avec la configuration donnée dans le guide.

**Peut-on l'utiliser sans réseau ?**
Oui, sur un appareil préparé à l'avance. Les documents y sont chiffrés, puis envoyés au retour du réseau.

**Puis-je reprendre l'autorisation de mon client ?**
Oui. Importez son PDF : le texte, les champs et les signatures sont repris, et vous relisez avant d'enregistrer. Un document scanné ne peut pas être importé.

**Que se passe-t-il si je supprime un modèle ?**
Il n'est plus proposé. Les documents déjà signés restent dans l'historique.

**Puis-je partir avec mes données ?**
À tout moment : export ZIP de tous les PDF avec un tableau récapitulatif, ou sauvegarde complète. Le guide explique comment changer d'hébergeur.

**Les emails arrivent en spam.**
Utilisez un serveur SMTP et vérifiez SPF et DKIM : les étapes sont dans le [guide d'installation](docs/installation.md#emails--smtp-ou-pas-).

## Sécurité

Belsign traite des données personnelles, y compris de mineurs. Une revue de sécurité complète du code a été faite avant la version 1.0, puis avant la version 1.5. Les mesures intégrées, et ce qui reste à la charge de l'exploitant, sont décrites dans **[docs/securite.md](docs/securite.md)**.

Pour signaler une faille, consultez **[SECURITY.md](SECURITY.md)**.

## Documentation

| Document | Contenu |
|---|---|
| [docs/installation.md](docs/installation.md) | Installation, emails, mise à jour, sauvegarde, restauration, changement d'hébergeur, dépannage |
| [docs/securite.md](docs/securite.md) | Mesures de sécurité et recommandations |
| [docs/rgpd.md](docs/rgpd.md) | Conservation, suppression automatique, registre, clause pour vos contrats |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Développer, traduire, construire l'archive |
| [THIRD-PARTY-LICENSES.md](THIRD-PARTY-LICENSES.md) | Bibliothèques embarquées et leurs licences |
| [CHANGELOG.md](CHANGELOG.md) | Historique des versions |
| Aide intégrée | Dans l'application, bouton **?** du menu |

## Développer

Belsign est écrit en PHP, sans framework. L'installation de développement, la structure du code et la construction de l'archive sont décrites dans **[CONTRIBUTING.md](CONTRIBUTING.md)**.

## Licence

Belsign est distribué sous licence [MIT](LICENSE) © 2026-2027 Belprod.
