<?php /* Help content in English (included by public/aide.php). */ ?>
<nav class="card help-toc" aria-label="Contents">
    <strong>Contents</strong>
    <ol>
        <li><a href="#signer">Getting a document signed</a></li>
        <li><a href="#autrement">Signing remotely, by QR code or offline</a></li>
        <li><a href="#mineurs">Minors</a></li>
        <li><a href="#apres">After signing</a></li>
        <li><a href="#compte">My account and language</a></li>
        <?php if ($isAdmin): ?>
            <li><a href="#modeles">Creating and editing a template</a></li>
            <li><a href="#historique">Dashboard, history and export</a></li>
            <li><a href="#conservation">Retention and personal data</a></li>
            <li><a href="#utilisateurs">Users and invitations</a></li>
            <li><a href="#securite">Two-factor authentication</a></li>
            <li><a href="#reglages">Settings, backups and updates</a></li>
        <?php endif; ?>
        <li><a href="#questions">Frequently asked questions</a></li>
    </ol>
</nav>

<section id="signer">
    <h2>Getting a document signed</h2>
    <ol>
        <li><strong>Choose the template</strong> for the client or the shoot.</li>
        <li><strong>Read the information message</strong> to the person, or let them read it, then continue.</li>
        <li><strong>Fill in the form</strong>: first name, last name… The client, place and date of the previous document are carried over automatically during your session (use <em>Clear</em> to start afresh). Today's date is suggested by default.</li>
        <li><strong>Have them read the whole document</strong>: it is shown before the signature boxes, and its text no longer changes afterwards.</li>
        <li><strong>Have them sign</strong> in the box, with a finger or stylus on a tablet, or with the mouse. <em>Clear</em> lets them start again.</li>
        <li><strong>Check the signed document</strong> with the person, then click <em>Validate the document</em>. The PDF is then created and can no longer be changed.</li>
    </ol>
    <p class="muted">Tip: on a tablet, turn the screen to landscape to get more room for signing.</p>
    <p class="muted">The menu is hidden while signing. This avoids mistakes, but the device is still signed in to your account: stay with the person.</p>
</section>

<section id="autrement">
    <h2>Signing remotely, by QR code or offline</h2>
    <p>These three buttons are at the top of the page where you choose a template.</p>
    <h3>Send a link</h3>
    <p>
        The person receives a link by email, then a code at the same address. They fill in, read and sign on their phone or computer.
        The link is valid for 7 days, for a single document, and you can cancel it. <em>Send again</em> sends a new link and cancels the previous one. You are notified once they have signed.
    </p>
    <p>For a minor, send the link to their legal guardian: everyone signs on the same device.</p>
    <p class="muted">The code proves that the person reads that email address, not who they are. For an important document, prefer signing in person.</p>
    <h3>Shoot QR code</h3>
    <p>
        Create a QR code for the day, then display or print it. Each person scans it and signs on their own phone.
        Signatures appear on your screen: compare the name with an ID document or your call sheet, then click <em>Check</em>.
        The QR code stops by itself at midnight.
    </p>
    <p>Some people started without signing? <em>Delete unsigned entries</em>, below the list, removes them.</p>
    <h3>Offline</h3>
    <ol>
        <li><strong>Before you leave</strong>, with a network connection, open <em>Offline</em> on the tablet and tap <em>Prepare this device</em>. Bookmark the page.</li>
        <li><strong>On location</strong>, open that page again and collect signatures. Documents are kept encrypted on the device.</li>
        <li><strong>Once the network is back</strong>, open the page again: documents are sent, then the PDFs and emails are created.</li>
    </ol>
    <p class="muted">Send the documents within 7 days and do not clear the browser's data: until they are sent, they exist only on this device. Try it out before a real shoot.</p>
</section>

<section id="mineurs">
    <h2>Minors</h2>
    <p>
        If the template allows it, tick <em>The person is a minor</em> in the form: the fields for the legal guardian(s)
        appear. The first guardian is required, the second is optional.
    </p>
    <p>At the signing step, each guardian entered signs in their own box, in addition to the person themselves.</p>
    <p>The date of birth is asked for and Belsign checks the age: a minor cannot sign without a legal guardian.</p>
</section>

<section id="apres">
    <h2>After signing</h2>
    <ul>
        <li>The PDF can be downloaded straight away from the confirmation page.</li>
        <li>Depending on the template, a copy is emailed to the person who signed (if they gave their address) and/or to you.</li>
        <li>You can reopen a signed document for 30 days. After that, ask an administrator for it.</li>
        <li>A document that was started but not validated stays <em>to be finalised</em>: you will find it below the list of templates (<em>To resume</em>), and an administrator from the dashboard or the history.</li>
    </ul>
</section>

<section id="compte">
    <h2>My account and language</h2>
    <p>
        <strong>My account</strong>, in the profile menu (top right), lets you change your password and your language. The <strong>FR / EN</strong>
        switch in the menu also changes the language, which is remembered on your account.
    </p>
    <p>Forgot your password? Use the <em>Forgot your password?</em> link on the sign-in page: you will receive a link by email, valid for 1 hour.</p>
</section>

<?php if ($isAdmin): ?>
    <section id="modeles">
        <h2>Creating and editing a template</h2>
        <p>
            <strong>Templates</strong> &gt; <em>New template</em>: enter the client's name, the starting point
            (the <em>standard text</em>, recommended, the client's PDF, or a copy of an existing template) and the <em>document language</em>.
            You never start from a blank page.
        </p>
        <p>
            <strong>Import the client's PDF</strong>: Belsign picks up the text, headings, lists and logo, then places
            the fields and signatures it recognises. The PDF is shown next to the result, with a <em>To check</em> list:
            proofread the whole text before saving. The layout is Belsign's, not an exact copy of the PDF.
            A scanned document contains no text and cannot be imported. The PDF stays on your computer.
        </p>
        <p>The editor shows the document as an A4 page. The right-hand panel lets you:</p>
        <ul>
            <li><strong>Insert a field</strong> (Last name, Date, Place…): click in the text where you want it, then on the field. It appears in blue and will be replaced by what the person enters.</li>
            <li><strong>Add or remove a signature</strong>: each signature in the text shows <em>✕ Remove</em>.</li>
            <li><strong>Minors</strong>: switch the legal guardians section on or off. Paragraphs highlighted in orange only appear for a minor.</li>
            <li><strong>Copy by email</strong>: send the PDF to the person signing (their email will be asked for) and/or to the user who had the form filled in.</li>
            <li><strong>Duration and retention</strong>: duration of the authorisation, as written in the text, and number of years to keep proof afterwards (empty: value from the settings).</li>
            <li><strong>Client logo</strong>: image, size and position.</li>
            <li><strong>The person will fill in</strong>: the exact list of form fields, with a warning if a signature is missing.</li>
        </ul>
        <p><strong>Small text</strong>: place the cursor in a paragraph, then click <em>small</em> in the top bar. It becomes small italic text, ideal for "Personal data". Click again to undo.</p>
        <p>
            <em>Preview</em> opens the document filled with sample data, even before saving.
            Save with the button or <kbd>Cmd</kbd>/<kbd>Ctrl</kbd> + <kbd>S</kbd>.
            Untick <em>Offered for signing</em> to hide a template without deleting it.
        </p>
        <p><strong>Deleting a template</strong>: open it, then click <em>Delete this template</em> at the bottom of the right-hand panel. Its signed documents stay in the history; its links and QR codes that are still open stop working.</p>
        <p class="muted">Documents already signed never change, even if their template is edited afterwards.</p>
    </section>

    <section id="historique">
        <h2>Dashboard, history and export</h2>
        <p>
            The <strong>dashboard</strong> summarises activity: signed documents, documents to finalise,
            failed email copies, breakdown by month and by client.
            The <strong>history</strong> finds any document by client, last name, first name or date, ignoring accents.
            QR code signatures to check are reported on the dashboard and can be listed on their own.
            <em>Resend email</em> retries a copy that was not sent.
        </p>
        <p>
            <strong>Acting on several documents</strong>: tick them, or tick <em>Select all</em>, then choose
            <em>Download</em>, <em>Send by email</em> or <em>Delete</em>. The list is shown to you before anything is sent or deleted.
            An email is limited to 15 MB; above 5 documents, the PDFs are grouped in a ZIP archive.
        </p>
        <p>
            <em>Export (ZIP)</em> downloads all the documents found by the search: all the PDFs and a summary table
            (opens in Excel), for example to send to your legal team or post-production.
        </p>
    </section>

    <section id="conservation">
        <h2>Retention and personal data</h2>
        <p>
            A document is kept for the duration of the authorisation, then for the number of years set in <em>Settings</em> or in the template
            (5 by default). For a minor, it is kept at least until they turn 18, plus that number of years.
        </p>
        <p>
            <strong>History</strong> &gt; <em>Retention</em> lists the documents to delete, those started and never signed, and those whose deadline is near.
            By default, Belsign deletes nothing without your approval.
        </p>
        <p>
            <strong>Automatic deletion</strong> (optional, in the settings): every day, right after the backup, documents past their retention period
            are permanently deleted. You can receive a copy by email just before: if the email cannot be sent, nothing is deleted.
            Documents on hold, those with an unknown deadline and those never signed are not affected.
        </p>
        <p><em>Details</em>, in the history, opens a document's page:</p>
        <ul>
            <li><strong>The person withdraws their consent</strong>: the authorisation ends on the given date. The document is kept as proof of the past; tell the people who use the images.</li>
            <li><strong>Change the end date</strong>: if the person agreed in writing to another duration.</li>
            <li><strong>Put on hold</strong>: in case of a dispute, it can no longer be deleted.</li>
        </ul>
        <p>An <strong>email reminder</strong> can tell administrators, at most once a month, when documents need to be deleted. Turn it on in the settings. The reminder and automatic deletion both need the scheduled backup task.</p>
        <p class="muted">Existing backups still contain deleted documents. These rules do not replace legal advice.</p>
    </section>

    <section id="utilisateurs">
        <h2>Users and invitations</h2>
        <ul>
            <li><strong>User</strong>: chooses a template and gets documents signed. No access to the history or administration.</li>
            <li><strong>Administrator</strong>: full access (templates, history, users, settings).</li>
        </ul>
        <p>
            <em>Invite someone</em>: enter their email, role and language. They receive a link (valid for 7 days)
            to create their account and choose their password: you never know it. If the email does not arrive,
            the link is also shown to you so you can pass it on yourself.
        </p>
        <p>
            To remove someone's access, set their account to <em>Inactive</em>: their documents stay in the history.
            An account's page also lets you send them a password reset link.
        </p>
    </section>

    <section id="securite">
        <h2>Two-factor authentication</h2>
        <p>
            Required for administrators: on first sign-in, scan the QR code with an authenticator app
            (Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden…). After that, a 6-digit code
            is asked for at every sign-in. The account is called <em>belsign - application name</em> in the app's list.
        </p>
        <p>
            <strong>Keep your recovery codes</strong>: they let you sign in if you lose your phone. You can generate
            new ones in <em>My account</em>. If you lose your phone and have no recovery code, another administrator
            can reset your two-factor authentication from your account page.
        </p>
    </section>

    <section id="reglages">
        <h2>Settings, backups and updates</h2>
        <p>
            <strong>Settings</strong> are in the profile menu, at the top right.
        </p>
        <p>
            <strong>Settings</strong> &gt; <em>Branding</em>: application name, default language, retention period,
            personal data contact, logo, tab icon and accent colour.
        </p>
        <p><strong>Settings</strong> &gt; <em>Backup and updates</em>:</p>
        <ul>
            <li><em>Download a backup</em>: full archive (database, PDFs, signatures, logos). Keep it off the server.</li>
            <li><em>Backups to keep</em>: number of archives kept on the server; lower it if disk space runs short.</li>
            <li><em>Encrypt backups</em> (optional): they then open only with a password, in 7-Zip (Windows) or Keka (Mac). Note it down somewhere other than the server: without it, they are lost.</li>
            <li><em>Update now</em>: when a new version is available, it installs in one click, after an automatic backup. Your data and configuration are not changed.</li>
        </ul>
        <p class="muted">For an automatic daily backup, the scheduled task is described in the installation guide.</p>
    </section>
<?php endif; ?>

<section id="questions">
    <h2>Frequently asked questions</h2>
    <details>
        <summary>The person made a mistake with their signature.</summary>
        <p>While signing, <em>Clear</em> lets them start again. At the review step, <em>Redo the signatures</em> takes you back to the signature boxes, as long as the document has not been validated.</p>
    </details>
    <details>
        <summary>There is a mistake in a document that has already been validated.</summary>
        <p>A validated document can no longer be changed: that is what guarantees its value. Have a new document signed.</p>
    </details>
    <details>
        <summary>The email copy did not arrive.</summary>
        <p>Check the spam folder and the address entered. The PDF can still be downloaded from the confirmation page or, for an administrator, from the history, where the email can also be resent.</p>
    </details>
    <details>
        <summary>The update or backup fails.</summary>
        <p>The hosting disk space is often full. Delete old backups, or keep fewer of them in the settings, then try again.</p>
    </details>
    <details>
        <summary>I forgot my password.</summary>
        <p>Click <em>Forgot your password?</em> on the sign-in page. You can also ask an administrator to send you a reset link.</p>
    </details>
    <details>
        <summary>I lost my phone (two-factor authentication).</summary>
        <p>Use one of your recovery codes (link under the code field). Otherwise, another administrator can reset your two-factor authentication.</p>
    </details>
</section>
