# RGPD et conservation des documents

Ce guide explique ce que Belsign fait, ce qui reste à votre charge, et propose des textes à adapter.

> **Ce document n'est pas un conseil juridique.** Faites relire vos textes, vos durées et votre contrat client par un avocat ou votre délégué à la protection des données.

## Qui est responsable ?

Dans le cas habituel, une société de production fait signer des autorisations pour son client :

- **le client** au nom duquel l'autorisation est donnée est le plus souvent *responsable du traitement* ;
- **la société de production**, qui héberge Belsign, est alors son *sous-traitant* ;
- **l'hébergeur** est un sous-traitant de la société de production.

Si vous faites signer pour votre propre compte, vous êtes le responsable du traitement.

## Combien de temps garder un document ?

La loi ne fixe pas de durée unique. Belsign applique cette règle, réglable :

| Situation | À conserver jusqu'à |
|---|---|
| Personne majeure | fin de l'autorisation **+ N années** |
| Personne mineure | la plus tardive de ces deux dates : fin de l'autorisation + N années, ou **18 ans + N années** |
| Consentement retiré | la règle est la même, à partir de la date du retrait |
| Litige en cours | tant que le document est **gelé** |

**N vaut 5 par défaut** : c'est le délai de droit commun pour agir en justice en France (article 2224 du Code civil). Pour un mineur, ce délai ne court pas avant sa majorité (article 2235).

Exemple : autorisation de 5 ans signée le 10 mars 2027 par une personne majeure, à conserver jusqu'au 10 mars 2037.

Où régler ces durées :

- **à l'installation**, puis dans **Réglages > Conservation et données personnelles** : la valeur par défaut de N ;
- **dans chaque modèle**, carte *Durée et conservation* : la durée de l'autorisation, et N si ce client demande une autre valeur.

Les durées sont enregistrées avec chaque document à sa création : modifier un modèle ne change pas les documents existants. Les documents créés avant la version 1.3.0 suivent les réglages en cours.

## Ce que fait Belsign

- Il calcule l'échéance de chaque document et signale ceux qui l'ont dépassée (**Historique > Conservation** et tableau de bord).
- **Par défaut, il ne supprime rien de lui-même** : un administrateur vérifie la liste et confirme. La suppression automatique est une option (voir ci-dessous).
- Il signale les documents commencés et jamais signés depuis plus de 30 jours.
- Il permet d'enregistrer un retrait de consentement, de changer la date de fin et de geler un document.
- Il tient un journal des suppressions, envois, retraits et gels, sans nommer les personnes dont le document a été supprimé.
- Il limite l'accès : 30 jours après la signature, seuls les administrateurs peuvent ouvrir un document.
- Il peut envoyer un rappel aux administrateurs quand des documents sont à supprimer, une fois par mois au plus et sans nommer personne (**Réglages**, désactivé par défaut).
- Il efface les liens de signature, et l'adresse email qu'ils contiennent, 30 jours après leur fin (tâche planifiée, ou création d'un nouveau lien).
- Le texte standard des nouveaux modèles informe la personne. L'éditeur propose d'ajouter ce paragraphe aux modèles plus anciens.

## Suppression automatique (facultative)

**Réglages > Conservation et données personnelles** propose de supprimer automatiquement les documents dont la durée de conservation est passée. L'option est désactivée par défaut.

- La suppression a lieu chaque jour, par la tâche planifiée, juste après une sauvegarde réussie.
- Elle est **définitive** : PDF, signatures et informations saisies. Le journal garde le numéro, le modèle et la date, sans nom.
- Ne sont **jamais** concernés : les documents gelés, ceux dont l'échéance est inconnue et ceux qui n'ont pas été signés.
- **Copie par email** : vous pouvez recevoir les PDF juste avant leur suppression. Si l'email ne part pas, rien n'est supprimé et la page *Conservation* le signale.

Avant de l'activer, vérifiez la durée de conservation : les réglages indiquent combien de documents sont déjà concernés.

> La copie reçue par email contient les mêmes données personnelles. La garder revient à prolonger la conservation : ne l'activez que si vous en avez une raison, et supprimez-la dès qu'elle ne sert plus.

## Signature à distance, par QR code ou hors connexion

- **À distance** : l'adresse email sert à envoyer le lien et le code. Elle est aussi inscrite dans le PDF, comme preuve, et suit donc la durée de conservation du document.
- **Valeur de la signature** : c'est une signature électronique simple. Le code prouve l'accès à l'adresse email, pas l'identité. Faites valider cet usage par votre avocat, surtout pour une personne mineure : Belsign ne vérifie pas le lien avec le représentant légal.
- **Saisies jamais signées** : elles contiennent déjà des données personnelles. Pour un QR code, un lien les supprime toutes depuis sa page ; les autres sont signalées dans *Conservation*.
- **QR code** : vérifiez chaque personne sur place ; c'est ce contrôle qui relie la signature à la bonne personne.
- **Hors connexion** : jusqu'à leur envoi, les documents n'existent que sur l'appareil, sous forme chiffrée. Si l'appareil est perdu, ils y restent illisibles, mais ils sont à refaire signer.

## Ce qui reste à votre charge

1. **Décider et supprimer** : consultez la page *Conservation* au moins une fois par an, même avec la suppression automatique : les documents jamais signés ou sans échéance connue restent à votre main.
2. **Les sauvegardes** : un document supprimé reste dans les archives déjà faites. Celles du serveur sont remplacées au fil du temps ; supprimez aussi les anciennes copies gardées ailleurs.
3. **Les copies envoyées** : un PDF envoyé par email ou exporté n'est plus sous le contrôle de Belsign.
4. **Répondre aux demandes** (accès, rectification, effacement, retrait) dans un délai d'un mois. L'historique retrouve les documents d'une personne par son nom.
5. **Tenir le registre** et signer un contrat de sous-traitance avec vos clients et votre hébergeur.
6. **En cas de fuite de données** : prévenir le responsable du traitement sans attendre. Il dispose de 72 heures pour la notifier à la CNIL si elle présente un risque pour les personnes.

## Modèle de fiche pour votre registre

| | |
|---|---|
| **Traitement** | Gestion des autorisations de droit à l'image |
| **Finalités** | Recueillir l'autorisation, l'appliquer, en garder la preuve |
| **Base légale** | Consentement, puis intérêt légitime à conserver la preuve |
| **Personnes concernées** | Personnes filmées ou photographiées, représentants légaux des mineurs |
| **Données** | Nom, prénom, adresse, email, téléphone, date et lieu de naissance (selon le modèle), signature manuscrite, mode et heure de signature |
| **Destinataires** | Équipe de production, client concerné, hébergeur |
| **Conservation** | Durée de l'autorisation + [N] années ; pour un mineur, au moins jusqu'à ses [18 + N] ans |
| **Transferts hors UE** | [Aucun si l'hébergeur est dans l'Union européenne] |
| **Sécurité** | HTTPS, double authentification des administrateurs, accès limité, sauvegardes, journal |

## Modèle de clause pour votre contrat client

> **Données personnelles.** Pour les autorisations de droit à l'image recueillies dans le cadre de la prestation, [le Client] est responsable du traitement et [le Prestataire] agit comme sous-traitant, au sens de l'article 28 du RGPD.
>
> Le Prestataire traite ces données uniquement pour recueillir les autorisations, les conserver et les transmettre au Client, sur ses instructions. Il veille à leur confidentialité et à leur sécurité, et informe le Client dans les meilleurs délais de toute violation de données ou demande d'une personne concernée. Il l'aide à y répondre et tient à sa disposition les informations nécessaires pour démontrer le respect de ces obligations.
>
> Le Prestataire fait appel à [hébergeur, pays] pour l'hébergement. Il informe le Client de tout changement de sous-traitant, auquel le Client peut s'opposer.
>
> Les documents sont conservés pendant la durée de l'autorisation, puis [N] années et, pour un mineur, au moins jusqu'à ses [18 + N] ans. À la fin du contrat, le Prestataire remet les documents au Client ou les supprime, au choix de celui-ci.

## Sources

- [CNIL : les durées de conservation des données](https://www.cnil.fr/fr/les-durees-de-conservation-des-donnees)
- [CNIL : sous-traitance](https://www.cnil.fr/fr/sous-traitant)
- [Règlement (UE) 2016/679](https://eur-lex.europa.eu/eli/reg/2016/679/oj)
