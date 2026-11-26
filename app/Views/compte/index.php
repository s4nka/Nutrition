<?php
/**
 * « Mon compte » : informations de l'utilisateur et changement de mot de passe.
 * Variables : $utilisateurConnecte, $erreurs (champ => message),
 * $etiquettes (patient, phase 8D : ses allergies et exclusions pour la saisie par étiquettes).
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\Nutritionniste;
use App\Models\Patient;
use App\Models\Utilisateur;

$filAriane = [['Mon compte', null]];
$u = $utilisateurConnecte;
// L'espace patient est une colonne étroite (720 px au plus) : les deux cartes y sont
// empilées sur toute la largeur. L'espace équipe, plus large, les place côte à côte.
$estPatient = $u instanceof Patient;
$colonneInfos = $estPatient ? 'col-12' : 'col-lg-5';
$colonneMotDePasse = $estPatient ? 'col-12' : 'col-lg-7';

?>
<h1 class="titre-page">Mon compte</h1>

<div class="row g-4">
    <div class="<?= e($colonneInfos) ?>">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-person-vcard text-primary me-1" aria-hidden="true"></i> Mes informations</h2>
            <dl class="liste-infos">
                <dt>Nom</dt>
                <dd><?= e($u->getNomComplet()) ?></dd>
                <dt>E-mail</dt>
                <dd><?= e($u->getEmail()) ?></dd>
                <dt>Rôle</dt>
                <dd><span class="badge badge-role"><?= e($u->getLibelleRole()) ?></span></dd>
                <?php if ($u instanceof Nutritionniste): ?>
                    <dt>Téléphone</dt>
                    <dd><?= e($u->getTelephone() ?? Format::INCONNU) ?></dd>
                    <dt>Spécialité</dt>
                    <dd><?= e($u->getSpecialite() ?? Format::INCONNU) ?></dd>
                <?php endif; ?>
                <?php $referent = $u instanceof Patient ? $u->getNutritionniste() : null; ?>
                <?php if ($referent !== null): ?>
                    <dt>Mon nutritionniste</dt>
                    <dd>
                        <?= e($referent->getNomComplet()) ?><br>
                        <a href="mailto:<?= e($referent->getEmail()) ?>"><?= e($referent->getEmail()) ?></a>
                    </dd>
                <?php elseif ($u instanceof Patient): ?>
                    <dt>Mon nutritionniste</dt>
                    <dd>Aucun pour l'instant <span class="d-block small text-body-secondary"><?= $u->estInscriptionRefusee()
                        ? 'Inscription non acceptée : contactez la clinique.' : 'Inscription en cours de traitement.' ?></span></dd>
                <?php endif; ?>
                <dt>Compte créé le</dt>
                <dd><?= e(Format::date(substr((string) $u->getDateCreation(), 0, 10))) ?></dd>
                <dt>Dernière connexion</dt>
                <dd><?= e(Format::dateHeure($u->getDerniereConnexion())) ?></dd>
            </dl>
            <?php if ($u->getRole() !== Utilisateur::ROLE_CHEF): ?>
                <p class="small text-body-secondary mb-0">
                    Pour modifier ces informations, adressez-vous
                    <?php if ($u instanceof Patient && $u->estEnAttenteAffectation()): ?>
                        à la clinique (<?= e(CLINIQUE_TELEPHONE) ?>).
                    <?php else: ?>
                        <?= $u instanceof Patient ? 'à votre nutritionniste.' : 'au nutritionniste chef.' ?>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
            <?php if ($u instanceof Patient && !$u->estEnAttenteAffectation()): ?>
                <div class="bloc-message small mt-3">
                    <i class="bi bi-envelope me-1 text-primary" aria-hidden="true"></i>
                    Le suivi ne vous convient pas, ou vous avez un problème à signaler ?
                    Écrivez au nutritionniste responsable, en toute confidentialité.
                    <a href="<?= e(url('patient/demandes')) ?>" class="d-block mt-1 fw-semibold">Mes demandes</a>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <?php if ($estPatient): ?>
        <?php // Phase 8D : le patient déclare SES allergies ; celles de son nutritionniste sont verrouillées. ?>
        <div class="col-12">
            <section class="carte" id="mes-allergies">
                <h2 class="h5 mb-1"><i class="bi bi-exclamation-triangle text-primary me-1" aria-hidden="true"></i> Mes allergies et intolérances</h2>
                <p class="small text-body-secondary">
                    Votre nutritionniste en tient compte pour composer vos repas, et un avertissement apparaît
                    sur un plat qui en contient. Les étiquettes avec un cadenas ont été ajoutées par votre nutritionniste :
                    parlez-en avec lui pour les modifier.
                </p>
                <form method="post" action="<?= e(url('compte/exclusions')) ?>" novalidate>
                    <?= Csrf::champ() ?>
                    <?php
                    $idChamp = 'saisie-mes-exclusions';
                    $libelle = 'Allergies, intolérances ou aliments que je ne mange pas';
                    $aide = 'Tapez au moins 2 lettres, puis choisissez dans la liste. Touchez une étiquette pour changer son niveau.';
                    $erreurEtiquettes = $erreurs['exclusions'] ?? null;
                    require RACINE . '/app/Views/partials/saisie_etiquettes.php';
                    ?>
                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <a href="<?= e(url('compte/index')) ?>" class="btn btn-outline-secondary">Annuler</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer mes allergies
                        </button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>

    <div class="<?= e($colonneMotDePasse) ?>">
        <section class="carte">
            <h2 class="h5 mb-3"><i class="bi bi-shield-lock text-primary me-1" aria-hidden="true"></i> Changer mon mot de passe</h2>
            <form method="post" action="<?= e(url('compte/mot-de-passe')) ?>" novalidate>
                <?= Csrf::champ() ?>
                <div class="mb-3">
                    <label for="ancien" class="form-label">Mot de passe actuel <span class="obligatoire" aria-hidden="true">*</span></label>
                    <input type="password" class="<?= classeChamp($erreurs, 'ancien') ?>" id="ancien" name="ancien"
                           autocomplete="current-password" required>
                    <?= erreurChamp($erreurs, 'ancien') ?>
                </div>
                <div class="mb-3">
                    <label for="nouveau" class="form-label">Nouveau mot de passe <span class="obligatoire" aria-hidden="true">*</span></label>
                    <input type="password" class="<?= classeChamp($erreurs, 'nouveau') ?>" id="nouveau" name="nouveau"
                           autocomplete="new-password" aria-describedby="aideMotDePasse" required minlength="8">
                    <div id="aideMotDePasse" class="form-text">Au moins 8 caractères, dont une lettre et un chiffre.</div>
                    <?= erreurChamp($erreurs, 'nouveau') ?>
                </div>
                <div class="mb-4">
                    <label for="confirmation" class="form-label">Confirmation du nouveau mot de passe <span class="obligatoire" aria-hidden="true">*</span></label>
                    <input type="password" class="<?= classeChamp($erreurs, 'confirmation') ?>" id="confirmation" name="confirmation"
                           autocomplete="new-password" required>
                    <?= erreurChamp($erreurs, 'confirmation') ?>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <a href="<?= e(url('compte/index')) ?>" class="btn btn-outline-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
