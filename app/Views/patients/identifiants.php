<?php
/**
 * Identifiants à remettre au patient. Le mot de passe n'est affiché qu'ici, une seule fois.
 * Variables : $patient, $motDePasse, $creation (true après création, false après réinitialisation), $adresse.
 */
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Patients', 'patients/liste'],
    [$patient->getNomComplet(), 'patients/voir', ['id' => $patient->getId()]], ['Identifiants', null]];
$texte = "Adresse : $adresse\nIdentifiant : " . $patient->getEmail() . "\nMot de passe provisoire : $motDePasse";
?>
<div class="row justify-content-center">
    <div class="col-lg-8 col-xl-6">
        <section class="carte">
            <div class="text-center mb-3">
                <i class="bi bi-<?= $creation ? 'person-check' : 'key' ?> etat-vide-icone" aria-hidden="true"></i>
                <h1 class="h4"><?= $creation ? 'Dossier créé' : 'Mot de passe réinitialisé' ?></h1>
                <p class="text-body-secondary mb-0">Remettez ces identifiants à <?= e($patient->getNomComplet()) ?>.</p>
            </div>
            <dl class="liste-infos identifiants mb-3">
                <dt>Adresse</dt>
                <dd><?= e($adresse) ?></dd>
                <dt>Identifiant</dt>
                <dd class="police-mono"><?= e($patient->getEmail()) ?></dd>
                <dt>Mot de passe provisoire</dt>
                <dd class="police-mono fs-5 fw-bold" id="motDePasseAffiche"><?= e($motDePasse) ?></dd>
            </dl>
            <div class="alert alert-warning small" role="note">
                <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>
                Ce mot de passe ne sera <strong>plus jamais affiché</strong>. Notez-le ou copiez-le maintenant.
                Le patient pourra le changer dans « Mon compte ».
            </div>
            <textarea class="visually-hidden" id="texteIdentifiants" readonly aria-hidden="true" tabindex="-1"><?= e($texte) ?></textarea>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <button type="button" class="btn btn-primary" data-copier="texteIdentifiants">
                    <i class="bi bi-clipboard me-1" aria-hidden="true"></i> Copier les identifiants
                </button>
                <a href="<?= e(url('patients/voir', ['id' => $patient->getId()])) ?>" class="btn btn-outline-secondary">Aller au dossier</a>
            </div>
        </section>
    </div>
</div>
