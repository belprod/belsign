<?php /* Contenu de l'aide en francais (inclus par public/aide.php). */ ?>
<nav class="card help-toc" aria-label="Sommaire">
    <strong>Sommaire</strong>
    <ol>
        <li><a href="#signer">Faire signer un document</a></li>
        <li><a href="#autrement">Signer à distance, par QR code ou hors connexion</a></li>
        <li><a href="#mineurs">Personne mineure</a></li>
        <li><a href="#apres">Après la signature</a></li>
        <li><a href="#compte">Mon compte et langue</a></li>
        <?php if ($isAdmin): ?>
            <li><a href="#modeles">Créer et modifier un modèle</a></li>
            <li><a href="#historique">Tableau de bord, historique et export</a></li>
            <li><a href="#conservation">Conservation et données personnelles</a></li>
            <li><a href="#utilisateurs">Utilisateurs et invitations</a></li>
            <li><a href="#securite">Double authentification</a></li>
            <li><a href="#reglages">Réglages, sauvegardes et mises à jour</a></li>
        <?php endif; ?>
        <li><a href="#questions">Questions fréquentes</a></li>
    </ol>
</nav>

<section id="signer">
    <h2>Faire signer un document</h2>
    <ol>
        <li><strong>Choisissez le modèle</strong> correspondant au client ou au tournage.</li>
        <li><strong>Lisez le message d'information</strong> à la personne, ou faites-le-lui lire, puis continuez.</li>
        <li><strong>Remplissez le formulaire</strong> : nom, prénom… Le client, le lieu et la date du document précédent sont repris automatiquement pendant votre session (lien <em>Vider</em> pour repartir de zéro). La date du jour est proposée par défaut.</li>
        <li><strong>Faites lire le document en entier</strong> : il s'affiche avant les cadres de signature, et son texte ne change plus ensuite.</li>
        <li><strong>Faites signer</strong> dans le cadre, avec le doigt ou un stylet sur tablette, ou à la souris. Le bouton <em>Effacer</em> permet de recommencer.</li>
        <li><strong>Vérifiez le document signé</strong> avec la personne, puis cliquez sur <em>Valider le document</em>. Le PDF est alors créé et ne peut plus être modifié.</li>
    </ol>
    <p class="muted">Astuce : sur tablette, tournez l'écran à l'horizontale pour avoir plus de place pour signer.</p>
    <p class="muted">Le menu est masqué pendant la signature. Cela évite les mauvaises manipulations, mais l'appareil reste connecté à votre compte : restez à côté de la personne.</p>
</section>

<section id="autrement">
    <h2>Signer à distance, par QR code ou hors connexion</h2>
    <p>Ces trois boutons sont en haut de la page <strong>Faire signer</strong>.</p>
    <h3>Envoyer un lien</h3>
    <p>
        La personne reçoit un lien par email, puis un code à la même adresse. Elle remplit, lit et signe sur son téléphone ou son ordinateur.
        Le lien est valable 7 jours, pour un seul document, et vous pouvez l'annuler. <em>Relancer</em> envoie un nouveau lien et annule l'ancien. Vous êtes prévenu quand elle a signé.
    </p>
    <p>Pour une personne mineure, envoyez le lien à son représentant légal : tous signent sur le même appareil.</p>
    <p class="muted">Le code prouve que la personne lit cette adresse email, pas son identité. Pour un document important, préférez une signature sur place.</p>
    <h3>QR code de tournage</h3>
    <p>
        Créez un QR code pour la journée, puis affichez-le ou imprimez-le. Chacun le scanne et signe sur son propre téléphone.
        Les signatures arrivent sur votre écran : comparez le nom avec une pièce d'identité ou votre feuille de service, puis cliquez sur <em>Vérifier</em>.
        Le QR code s'arrête tout seul le soir à minuit.
    </p>
    <p>Certains ont commencé sans signer ? <em>Supprimer les saisies non signées</em>, sous la liste, les efface.</p>
    <h3>Hors connexion</h3>
    <ol>
        <li><strong>Avant de partir</strong>, avec du réseau, ouvrez <em>Hors connexion</em> sur la tablette et touchez <em>Préparer cet appareil</em>. Gardez la page en favori.</li>
        <li><strong>Sur place</strong>, rouvrez cette page et faites signer. Les documents sont gardés chiffrés sur l'appareil.</li>
        <li><strong>Au retour du réseau</strong>, rouvrez la page : les documents partent, puis les PDF et les emails sont créés.</li>
    </ol>
    <p class="muted">Envoyez les documents dans les 7 jours et n'effacez pas les données du navigateur : ils n'existent que sur cet appareil jusqu'à leur envoi. Faites un essai avant un vrai tournage.</p>
</section>

<section id="mineurs">
    <h2>Personne mineure</h2>
    <p>
        Si le modèle le prévoit, cochez <em>La personne est mineure</em> dans le formulaire : les champs du ou des
        représentants légaux apparaissent. Le premier représentant est obligatoire, le second facultatif.
    </p>
    <p>À l'étape de signature, chaque représentant saisi signe dans son propre cadre, en plus de la personne elle-même.</p>
    <p>La date de naissance est demandée et Belsign vérifie l'âge : une personne mineure ne peut pas signer sans représentant légal.</p>
</section>

<section id="apres">
    <h2>Après la signature</h2>
    <ul>
        <li>Le PDF peut être téléchargé tout de suite depuis la page de confirmation.</li>
        <li>Selon le modèle, une copie est envoyée par email à la personne qui a signé, si elle a donné son adresse, et/ou à vous.</li>
        <li>Vous pouvez rouvrir un document signé pendant 30 jours. Ensuite, demandez-le à un administrateur.</li>
        <li>Un document commencé mais pas validé reste <em>à finaliser</em> : vous le retrouvez sous la liste des modèles (<em>À reprendre</em>), et un administrateur depuis le tableau de bord ou l'historique.</li>
    </ul>
</section>

<section id="compte">
    <h2>Mon compte et langue</h2>
    <p>
        <strong>Mon compte</strong>, dans le menu du profil (en haut à droite), permet de changer votre mot de passe et votre langue. Le sélecteur <strong>FR / EN</strong>
        du menu change aussi la langue, qui est mémorisée sur votre compte.
    </p>
    <p>Mot de passe oublié ? Utilisez le lien <em>Mot de passe oublié</em> de la page de connexion : vous recevrez un lien par email, valable 1 heure.</p>
</section>

<?php if ($isAdmin): ?>
    <section id="modeles">
        <h2>Créer et modifier un modèle</h2>
        <p>
            <strong>Modèles</strong> &gt; <em>Nouveau modèle</em> : indiquez le nom du client, le point de départ
            (le <em>texte standard</em>, recommandé, le PDF du client, ou la copie d'un modèle existant) et la <em>langue du document</em>.
            On ne part jamais d'une page vide.
        </p>
        <p>
            <strong>Importer le PDF du client</strong> : Belsign reprend le texte, les titres, les listes et le logo, puis place
            les champs et les signatures qu'il reconnaît. Le PDF s'affiche à côté du résultat, avec la liste <em>À vérifier</em> :
            relisez tout le texte avant d'enregistrer. La mise en page est celle de Belsign, pas une copie exacte du PDF.
            Un document scanné ne contient pas de texte et ne peut pas être importé. Le PDF reste sur votre ordinateur.
        </p>
        <p>L'éditeur affiche le document comme une page A4. Le panneau de droite permet de :</p>
        <ul>
            <li><strong>Insérer un champ</strong> (Nom, Date, Lieu…) : cliquez dans le texte à l'endroit voulu, puis sur le champ. Il apparaît en bleu et sera remplacé par la saisie de la personne.</li>
            <li><strong>Ajouter ou retirer une signature</strong> : chaque signature placée affiche <em>✕ Retirer</em>.</li>
            <li><strong>Personnes mineures</strong> : activez ou désactivez la partie représentants légaux. Les paragraphes surlignés en orange n'apparaissent que pour une personne mineure.</li>
            <li><strong>Copie par email</strong> : envoyer le PDF à la personne qui signe, dont l'email sera demandé, et/ou à l'utilisateur qui fait remplir la fiche.</li>
            <li><strong>Durée et conservation</strong> : durée de l'autorisation, telle qu'écrite dans le texte, et nombre d'années pendant lesquelles garder la preuve ensuite (vide : valeur des réglages).</li>
            <li><strong>Logo du client</strong> : image, taille et position.</li>
            <li><strong>La personne devra remplir</strong> : la liste exacte des champs du formulaire, avec une alerte s'il manque une signature.</li>
        </ul>
        <p><strong>Écrire en petit</strong> : placez le curseur dans un paragraphe, puis cliquez sur <em>petit</em> dans la barre du haut. Il passe en petit texte italique, idéal pour « Données personnelles ». Un second clic l'annule.</p>
        <p>
            <em>Aperçu</em> ouvre le document rempli avec des données fictives, même avant d'enregistrer.
            Enregistrez avec le bouton ou <kbd>Cmd</kbd>/<kbd>Ctrl</kbd> + <kbd>S</kbd>.
            Décochez <em>Proposé à la signature</em> pour masquer un modèle sans le supprimer.
        </p>
        <p><strong>Supprimer un modèle</strong> : ouvrez-le, puis cliquez sur <em>Supprimer ce modèle</em>, en bas du panneau de droite. Ses documents signés restent dans l'historique ; ses liens et QR codes encore ouverts ne fonctionnent plus.</p>
        <p class="muted">Les documents déjà signés ne changent jamais, même si leur modèle est modifié ensuite.</p>
    </section>

    <section id="historique">
        <h2>Tableau de bord, historique et export</h2>
        <p>
            Le <strong>tableau de bord</strong> résume l'activité : documents signés, documents à finaliser,
            copies email en échec, répartition par mois et par client.
            L'<strong>historique</strong> retrouve n'importe quel document par client, nom, prénom ou date, sans tenir compte des accents.
            Les signatures par QR code à vérifier sont signalées sur le tableau de bord et peuvent être affichées seules.
            <em>Renvoyer l'email</em> relance une copie qui n'est pas partie.
        </p>
        <p>
            <strong>Agir sur plusieurs documents</strong> : cochez-les, ou cochez <em>Tout sélectionner</em>, puis choisissez
            <em>Télécharger</em>, <em>Envoyer par email</em> ou <em>Supprimer</em>. La liste vous est montrée avant tout envoi et toute suppression.
            Un envoi est limité à 15 Mo ; au-delà de 5 documents, les PDF sont réunis dans une archive ZIP.
        </p>
        <p>
            <em>Exporter (ZIP)</em> télécharge tous les documents trouvés par la recherche : tous les PDF et un tableau
            récapitulatif (ouvrable dans Excel), à transmettre par exemple au service juridique ou à la post-production.
        </p>
    </section>

    <section id="conservation">
        <h2>Conservation et données personnelles</h2>
        <p>
            Un document est gardé pendant la durée de l'autorisation, puis le nombre d'années choisi dans <em>Réglages</em> ou dans le modèle
            (5 par défaut). Pour une personne mineure, il est gardé au moins jusqu'à ses 18 ans plus ce nombre d'années.
        </p>
        <p>
            <strong>Historique</strong> &gt; <em>Conservation</em> liste les documents à supprimer, ceux commencés et jamais signés, et ceux dont l'échéance approche.
            Par défaut, Belsign ne supprime rien sans votre accord.
        </p>
        <p>
            <strong>Suppression automatique</strong> (facultative, dans les réglages) : chaque jour, juste après la sauvegarde, les documents dont la durée de conservation est passée
            sont supprimés définitivement. Vous pouvez recevoir une copie par email juste avant : si l'email ne part pas, rien n'est supprimé.
            Les documents gelés, ceux dont l'échéance est inconnue et ceux jamais signés ne sont pas concernés.
        </p>
        <p><em>Détails</em>, dans l'historique, ouvre la fiche d'un document :</p>
        <ul>
            <li><strong>La personne retire son consentement</strong> : l'autorisation s'arrête à la date indiquée. Le document est gardé comme preuve du passé ; prévenez ceux qui utilisent les images.</li>
            <li><strong>Modifier la date de fin</strong> : si la personne a accepté par écrit une autre durée.</li>
            <li><strong>Geler le document</strong> : en cas de litige, il ne peut plus être supprimé.</li>
        </ul>
        <p>Un <strong>rappel par email</strong> peut prévenir les administrateurs, une fois par mois au plus, quand des documents sont à supprimer. Il s'active dans les réglages. Le rappel et la suppression automatique demandent la tâche planifiée des sauvegardes.</p>
        <p class="muted">Les sauvegardes déjà faites contiennent toujours les documents supprimés. Ces règles ne remplacent pas un conseil juridique.</p>
    </section>

    <section id="utilisateurs">
        <h2>Utilisateurs et invitations</h2>
        <ul>
            <li><strong>Utilisateur</strong> : choisit un modèle et fait signer des documents. Il n'a accès ni à l'historique ni à l'administration.</li>
            <li><strong>Administrateur</strong> : a accès à tout (modèles, historique, utilisateurs, réglages).</li>
        </ul>
        <p>
            <em>Inviter quelqu'un</em> : saisissez son email, son rôle et sa langue. La personne reçoit un lien (valable 7 jours)
            pour créer son compte et choisir son mot de passe : vous ne le connaissez jamais. Si l'email n'arrive pas,
            le lien vous est aussi affiché pour le transmettre vous-même.
        </p>
        <p>
            Pour retirer l'accès à quelqu'un, passez son compte en <em>Inactif</em> : ses documents restent dans l'historique.
            La fiche d'un compte permet aussi de lui envoyer un lien de réinitialisation du mot de passe.
        </p>
    </section>

    <section id="securite">
        <h2>Double authentification</h2>
        <p>
            Obligatoire pour les administrateurs : à la première connexion, scannez le QR code avec une application
            d'authentification (Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden…). Ensuite, un code
            à 6 chiffres vous est demandé à chaque connexion. Le compte s'appelle <em>belsign - nom de l'application</em> dans la liste.
        </p>
        <p>
            <strong>Conservez vos codes de secours</strong> : ils permettent de vous connecter si vous perdez votre téléphone.
            Vous pouvez en générer de nouveaux dans <em>Mon compte</em>. En cas de perte du téléphone sans code de secours,
            un autre administrateur peut réinitialiser votre double authentification depuis votre fiche.
        </p>
    </section>

    <section id="reglages">
        <h2>Réglages, sauvegardes et mises à jour</h2>
        <p>
            Les <strong>Réglages</strong> sont dans le menu du profil, en haut à droite.
        </p>
        <p>
            <strong>Réglages</strong> &gt; <em>Personnalisation</em> : nom de l'application, langue par défaut, durée de conservation,
            contact pour les données personnelles, logo, icône d'onglet et couleur d'accent.
        </p>
        <p>
            <strong>Réglages</strong> &gt; <em>Sauvegarde et mises à jour</em> :
        </p>
        <ul>
            <li><em>Télécharger une sauvegarde</em> : archive complète (base, PDF, signatures, logos). Conservez-la hors du serveur.</li>
            <li><em>Sauvegardes à conserver</em> : nombre d'archives gardées sur le serveur, à réduire si l'espace disque manque.</li>
            <li><em>Chiffrer les sauvegardes</em> (facultatif) : elles ne s'ouvrent plus qu'avec un mot de passe, dans 7-Zip (Windows) ou Keka (Mac). Notez-le hors du serveur : sans lui, elles sont perdues.</li>
            <li><em>Mettre à jour maintenant</em> : quand une nouvelle version est disponible, elle s'installe en un clic, après une sauvegarde automatique. Vos données et votre configuration ne sont pas modifiées.</li>
        </ul>
        <p class="muted">Pour une sauvegarde quotidienne automatique, la tâche planifiée est décrite dans la documentation d'installation.</p>
    </section>
<?php endif; ?>

<section id="questions">
    <h2>Questions fréquentes</h2>
    <details>
        <summary>La personne s'est trompée dans sa signature.</summary>
        <p>Pendant la signature, <em>Effacer</em> permet de recommencer. À l'étape de relecture, <em>Refaire les signatures</em> ramène aux cadres de signature, tant que le document n'est pas validé.</p>
    </details>
    <details>
        <summary>Une erreur s'est glissée dans un document déjà validé.</summary>
        <p>Un document validé ne peut plus être modifié, c'est ce qui garantit sa valeur. Faites signer un nouveau document.</p>
    </details>
    <details>
        <summary>La copie par email n'est pas arrivée.</summary>
        <p>Vérifiez le dossier spam et l'adresse saisie. Le PDF reste téléchargeable depuis la page de confirmation ou, pour un administrateur, depuis l'historique, où l'email peut aussi être renvoyé.</p>
    </details>
    <details>
        <summary>La mise à jour ou la sauvegarde échoue.</summary>
        <p>L'espace disque de l'hébergement est souvent plein. Supprimez d'anciennes sauvegardes, ou réduisez leur nombre dans les réglages, puis réessayez.</p>
    </details>
    <details>
        <summary>J'ai oublié mon mot de passe.</summary>
        <p>Cliquez sur <em>Mot de passe oublié</em> sur la page de connexion. Vous pouvez aussi demander à un administrateur de vous envoyer un lien de réinitialisation.</p>
    </details>
    <details>
        <summary>J'ai perdu mon téléphone (double authentification).</summary>
        <p>Utilisez un de vos codes de secours (lien sous le champ du code). Sinon, un autre administrateur peut réinitialiser votre double authentification.</p>
    </details>
</section>
