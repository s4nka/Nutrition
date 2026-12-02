<?php
/**
 * Dossier patient : identité (âge calculé, IMC), informations nutritionnelles,
 * allergies mises en évidence, notes, programme actif, brouillons et historique des programmes.
 * Variables : $patient, $referent (?Nutritionniste), $estChef, $nutritionnistes (chef : pour la réaffectation),
 *             $programmeActif (?Programme), $tauxActif (?float, RG13), $brouillons (Programme[]),
 *             $historique (Programme[]), $tauxHistorique (identifiant du programme => taux d'adhésion),
 *             $affectations (Affectation[] : historique des nutritionnistes),
 *             $platsRefuses (phase 8C : plats signalés par le patient, AvisRepas::pourPatient()),
 *             $demandesPatient (Demande[], chef seulement), $changementEnAttente (?Demande, chef seulement),
 *             $inscription (?Demande : demande d'inscription en ligne, chef seulement).
 * RG22 : un patient inscrit en ligne sans nutritionniste n'est visible que par le chef ; pas de
 * programme possible tant qu'il n'est pas affecté. Les informations de santé vides s'affichent
 * « À compléter lors de la première consultation ».
 * RG18 : la note interne d'une affectation, son lien avec une demande et les demandes du patient
 * ne sont affichés qu'au chef ; le nutritionniste voit seulement « date, ancien → nouveau, par qui ».
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\Patient;

$p = $patient;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    [$estChef ? 'Tous les patients' : 'Mes patients', 'patients/liste'],
    [$p->getNomComplet(), null],
];
$imc = $p->calculerImc();
$sansNutritionniste = $p->estEnAttenteAffectation();
$inscriptionEnAttente = $inscription !== null && $inscription->estEnAttente();
/** Valeur d'une information de santé, ou le rappel pour la première consultation. */
$aCompleter = 'À compléter lors de la première consultation';
?>
<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
    <div class="d-flex align-items-center gap-3">
        <span class="avatar avatar-grand" aria-hidden="true"><?= e($p->getInitiales()) ?></span>
        <div>
            <h1 class="titre-page mb-1"><?= e($p->getNomComplet()) ?></h1>
            <div class="d-flex flex-wrap gap-2 align-items-center small text-body-secondary">
                <?php if ($p->estActif()): ?>
                    <span class="badge badge-etat badge-actif">Compte actif</span>
                <?php else: ?>
                    <span class="badge badge-etat badge-inactif">Compte désactivé</span>
                <?php endif; ?>
                <?php if ($sansNutritionniste): ?>
                    <span class="badge badge-etat <?= $p->estInscriptionRefusee() ? 'badge-demande-refusee' : 'badge-demande-attente' ?>">
                        <?= $p->estInscriptionRefusee() ? 'Inscription refusée' : 'Inscription en attente' ?></span>
                    <span>Aucun nutritionniste pour l'instant</span>
                <?php else: ?>
                    <span>Suivi(e) par <?= e($referent?->getNomComplet() ?? Format::INCONNU) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('patients/modifier', ['id' => $p->getId()])) ?>" class="btn btn-outline-primary">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i> Modifier
        </a>
        <form method="post" action="<?= e(url('patients/reinitialiser-mot-de-passe', ['id' => $p->getId()])) ?>" class="m-0"
              data-confirmation="Générer un nouveau mot de passe provisoire pour <?= e($p->getNomComplet()) ?> ? L'ancien ne fonctionnera plus."
              data-confirmation-bouton="Réinitialiser le mot de passe">
            <?= Csrf::champ() ?>
            <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-key me-1" aria-hidden="true"></i> Réinitialiser le mot de passe</button>
        </form>
        <?php if ($estChef && $inscriptionEnAttente): ?>
            <a href="<?= e(url('demandes/voir', ['id' => $inscription->getId()])) ?>" class="btn btn-primary">
                <i class="bi bi-person-check me-1" aria-hidden="true"></i> Traiter l'inscription
            </a>
        <?php elseif ($estChef): ?>
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalReaffecter">
                <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> <?= $sansNutritionniste ? 'Affecter' : 'Réaffecter' ?>
            </button>
        <?php endif; ?>
        <?php if ($p->estActif()): ?>
            <form method="post" action="<?= e(url('patients/desactiver', ['id' => $p->getId()])) ?>" class="m-0"
                  data-confirmation="Êtes-vous sûr de vouloir désactiver le compte de <?= e($p->getNomComplet()) ?> ? Le patient ne pourra plus se connecter ; son dossier sera conservé."
                  data-confirmation-bouton="Désactiver le compte" data-confirmation-style="danger">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-person-dash me-1" aria-hidden="true"></i> Désactiver</button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= e(url('patients/reactiver', ['id' => $p->getId()])) ?>" class="m-0"
                  data-confirmation="Réactiver le compte de <?= e($p->getNomComplet()) ?> ? Le patient pourra de nouveau se connecter."
                  data-confirmation-bouton="Réactiver le compte">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-success"><i class="bi bi-person-check me-1" aria-hidden="true"></i> Réactiver</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($estChef && $changementEnAttente !== null): ?>
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2" role="note">
        <i class="bi bi-envelope-exclamation fs-5" aria-hidden="true"></i>
        <span class="flex-grow-1">Ce patient a une <strong>demande de changement de nutritionniste en attente</strong>
            (envoyée le <?= e(Format::date(substr($changementEnAttente->getDateCreation(), 0, 10))) ?>).</span>
        <a href="<?= e(url('demandes/voir', ['id' => $changementEnAttente->getId()])) ?>" class="btn btn-sm btn-primary">Traiter la demande</a>
    </div>
<?php endif; ?>

<?php if ($estChef && $sansNutritionniste && $inscription !== null): ?>
    <div class="alert <?= $inscriptionEnAttente ? 'alert-info' : 'alert-secondary' ?> d-flex flex-wrap align-items-center gap-2" role="note">
        <i class="bi bi-person-plus fs-5" aria-hidden="true"></i>
        <span class="flex-grow-1">
            <?php if ($inscriptionEnAttente): ?>
                <strong>Inscription en ligne en attente</strong> (envoyée le <?= e(Format::date(substr($inscription->getDateCreation(), 0, 10))) ?>) :
                choisissez le nutritionniste qui suivra cette personne. Aucun nutritionniste ne voit ce dossier pour l'instant.
            <?php else: ?>
                <strong>Inscription en ligne refusée</strong> le <?= e(Format::date(substr((string) $inscription->getDateTraitement(), 0, 10))) ?>.
                Le compte est conservé en consultation ; vous pouvez encore affecter cette personne à un nutritionniste.
            <?php endif; ?>
        </span>
        <a href="<?= e(url('demandes/voir', ['id' => $inscription->getId()])) ?>" class="btn btn-sm btn-primary">
            <?= $inscriptionEnAttente ? 'Traiter l\'inscription' : 'Voir la demande' ?>
        </a>
    </div>
<?php endif; ?>

<?php if ($p->aDesExclusions()): ?>
    <?php // Phase 8D : étiquettes regroupées par niveau (RG28 : l'accès au dossier a été vérifié). ?>
    <div class="alert alert-warning d-flex gap-2" role="note" id="allergies-patient">
        <i class="bi bi-exclamation-triangle-fill fs-5" aria-hidden="true"></i>
        <div class="flex-grow-1">
            <strong class="d-block mb-1">Allergies et aliments à éviter</strong>
            <?php
            $exclusions = $p->getExclusions();
            $avecDeclarant = true;
            $autresPrecisions = $p->getAllergies();
            require RACINE . '/app/Views/partials/exclusions_lecture.php';
            ?>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-6">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-person-vcard text-primary me-1" aria-hidden="true"></i> Identité</h2>
            <dl class="liste-infos mb-0">
                <dt>Sexe</dt>
                <dd><?= e(Patient::SEXES[$p->getSexe()] ?? Format::INCONNU) ?></dd>
                <dt>Date de naissance</dt>
                <dd><?= e(Format::date($p->getDateNaissance())) ?> <span class="text-body-secondary">(<?= e((string) $p->getAge()) ?> ans)</span></dd>
                <dt>Téléphone</dt>
                <dd><?= e($p->getTelephone() ?? Format::INCONNU) ?></dd>
                <dt>E-mail</dt>
                <dd><a href="mailto:<?= e($p->getEmail()) ?>"><?= e($p->getEmail()) ?></a> <span class="small text-body-secondary">(identifiant de connexion)</span></dd>
                <dt>Dossier créé le</dt>
                <dd><?= e(Format::date(substr((string) $p->getDateCreation(), 0, 10))) ?>
                    <?php if ($p->getDateConsentement() !== null): ?>
                        <span class="d-block small text-body-secondary">Inscription en ligne ; consentement (loi n° 18-07) donné le <?= e(Format::dateHeure($p->getDateConsentement())) ?></span>
                    <?php endif; ?></dd>
                <dt>Dernière connexion</dt>
                <dd><?= e($p->getDerniereConnexion() === null ? 'Jamais' : Format::dateHeure($p->getDerniereConnexion())) ?></dd>
            </dl>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-heart-pulse text-primary me-1" aria-hidden="true"></i> Informations nutritionnelles</h2>
            <dl class="liste-infos mb-0">
                <dt>Taille</dt>
                <dd><?= $p->getTailleCm() === null ? '<span class="a-completer">' . e($aCompleter) . '</span>' : e(Format::quantite($p->getTailleCm(), 'cm')) ?></dd>
                <dt>Poids</dt>
                <dd><?= $p->getPoidsKg() === null ? '<span class="a-completer">' . e($aCompleter) . '</span>' : e(Format::quantite($p->getPoidsKg(), 'kg')) ?></dd>
                <dt>IMC</dt>
                <dd>
                    <?php if ($imc === null): ?>
                        <span class="text-body-secondary">Taille et poids nécessaires</span>
                    <?php else: ?>
                        <strong><?= e(Format::nombre($imc, 1)) ?></strong> kg/m²
                        <span class="d-block small text-body-secondary">
                            <?= e($p->getCategorieImc()) ?><?= ($p->getAge() ?? 18) >= 18 ? ' (classification OMS)' : '' ?>
                        </span>
                    <?php endif; ?>
                </dd>
                <dt>Activité</dt>
                <dd><?= $p->getNiveauActivite() === null ? '<span class="a-completer">' . e($aCompleter) . '</span>' : e(Patient::NIVEAUX_ACTIVITE[$p->getNiveauActivite()]) ?></dd>
                <dt>Objectif</dt>
                <dd><?= $p->getObjectif() === null ? '<span class="a-completer">' . e($aCompleter) . '</span>' : e(Patient::OBJECTIFS[$p->getObjectif()]) ?></dd>
                <dt>Allergies</dt>
                <dd><?= !$p->aDesExclusions() ? '<span class="a-completer">' . e($aCompleter) . '</span>' : 'Voir l\'encadré en haut du dossier' ?></dd>
            </dl>
        </section>
    </div>

    <?php if ($p->getNotes() !== null): ?>
        <div class="col-12">
            <section class="carte">
                <h2 class="h5 mb-2"><i class="bi bi-journal text-primary me-1" aria-hidden="true"></i> Notes du nutritionniste</h2>
                <p class="mb-0 texte-multiligne"><?= e($p->getNotes()) ?></p>
            </section>
        </div>
    <?php endif; ?>

    <div class="col-lg-6">
        <section class="carte h-100">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 mb-0"><i class="bi bi-calendar-week text-primary me-1" aria-hidden="true"></i> Programme actif</h2>
                <?php if (!$sansNutritionniste): ?>
                    <a href="<?= e(url('programmes/creer', ['patient' => $p->getId()])) ?>" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Nouveau programme
                    </a>
                <?php endif; ?>
            </div>
            <?php if ($programmeActif !== null): ?>
                <div class="programme-actif mb-3">
                    <p class="fw-semibold mb-1">
                        <a href="<?= e(url('programmes/voir', ['id' => $programmeActif->getId()])) ?>" class="text-decoration-none"><?= e($programmeActif->getTitre()) ?></a>
                        <span class="badge badge-etat badge-programme-actif ms-1">Actif</span>
                    </p>
                    <p class="small mb-1">Du <?= e(Format::date($programmeActif->getDateDebut())) ?> au <?= e(Format::date($programmeActif->getDateFin())) ?>
                        · Élaboré par <?= e($programmeActif->getAuteurNom()) ?></p>
                    <p class="small mb-1">Taux d'adhésion jusqu'à aujourd'hui : <strong class="text-primary"><?= e(Format::pourcentage($tauxActif)) ?></strong></p>
                    <a href="<?= e(url('programmes/voir', ['id' => $programmeActif->getId()])) ?>" class="btn btn-outline-primary btn-sm mt-1">
                        <i class="bi bi-grid-3x3-gap me-1" aria-hidden="true"></i> Ouvrir l'éditeur
                    </a>
                    <a href="<?= e(url('programmes/suivi', ['id' => $programmeActif->getId()])) ?>" class="btn btn-outline-primary btn-sm mt-1">
                        <i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i> Voir le suivi
                    </a>
                </div>
            <?php else: ?>
                <div class="etat-vide py-3">
                    <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
                    <p class="text-body-secondary mb-0"><?= $sansNutritionniste
                        ? 'Un programme pourra être créé quand un nutritionniste aura été attribué.'
                        : 'Aucun programme actif pour ce patient.' ?></p>
                </div>
            <?php endif; ?>
            <?php if ($brouillons !== []): ?>
                <h3 class="h6 mt-3 mb-2">En préparation (pas encore acceptés par le patient)</h3>
                <ul class="liste-programmes">
                    <?php foreach ($brouillons as $b): ?>
                        <li>
                            <span>
                                <a href="<?= e(url('programmes/voir', ['id' => $b->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($b->getTitre()) ?></a>
                                <span class="d-block small text-body-secondary">Du <?= e(Format::date($b->getDateDebut())) ?> au <?= e(Format::date($b->getDateFin())) ?></span>
                            </span>
                            <span class="badge badge-etat badge-programme-<?= e($b->getStatut()) ?>"><?= e($b->getLibelleStatut()) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <?php // Phase 8C : plats signalés par le patient (« Ce plat ne me convient pas »), toutes propositions confondues. ?>
    <div class="col-12">
        <section class="carte" id="plats-refuses">
            <h2 class="h5 mb-3"><i class="bi bi-hand-thumbs-down text-primary me-1" aria-hidden="true"></i> Plats refusés par le patient</h2>
            <?php if ($platsRefuses === []): ?>
                <p class="text-body-secondary mb-0">Le patient n'a signalé aucun plat pour l'instant.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr><th scope="col">Plat</th><th scope="col">Raison</th><th scope="col">Signalé le</th><th scope="col">Programme</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($platsRefuses as $ligne): ?>
                                <?php $avis = $ligne['avis']; ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($avis->getRecetteNom()) ?></td>
                                    <td><?= e($avis->getTexteMotif()) ?></td>
                                    <td><?= e(Format::date($ligne['date_retour'])) ?></td>
                                    <td class="small text-body-secondary"><?= e($ligne['programme_titre'] ?? 'Programme supprimé') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-clock-history text-primary me-1" aria-hidden="true"></i> Historique des programmes</h2>
            <?php if ($historique === []): ?>
                <div class="etat-vide py-3">
                    <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
                    <p class="text-body-secondary mb-0">Aucun programme terminé pour l'instant.</p>
                </div>
            <?php else: ?>
                <ul class="liste-programmes">
                    <?php foreach ($historique as $h): ?>
                        <li>
                            <span>
                                <a href="<?= e(url('programmes/voir', ['id' => $h->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($h->getTitre()) ?></a>
                                <span class="d-block small text-body-secondary">Du <?= e(Format::date($h->getDateDebut())) ?> au <?= e(Format::date($h->getDateFin())) ?> · Élaboré par <?= e($h->getAuteurNom()) ?></span>
                                <span class="d-block small">Taux d'adhésion : <strong><?= e(Format::pourcentage($tauxHistorique[$h->getId()])) ?></strong></span>
                            </span>
                            <span class="d-flex gap-1">
                                <a href="<?= e(url('programmes/voir', ['id' => $h->getId()])) ?>" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-eye me-1" aria-hidden="true"></i> Consulter
                                </a>
                                <a href="<?= e(url('programmes/suivi', ['id' => $h->getId()])) ?>" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i> Suivi
                                </a>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <div class="<?= $estChef ? 'col-lg-6' : 'col-12' ?>">
        <section class="carte h-100" id="historique-nutritionnistes">
            <h2 class="h5 mb-3"><i class="bi bi-people text-primary me-1" aria-hidden="true"></i> Historique des nutritionnistes</h2>
            <?php if ($affectations === []): ?>
                <p class="text-body-secondary mb-0">Aucun historique enregistré.</p>
            <?php else: ?>
                <ol class="historique-affectations">
                    <?php foreach (array_reverse($affectations) as $a): ?>
                        <li>
                            <span class="small text-body-secondary"><?= e(Format::date(substr($a->getDateAffectation(), 0, 10))) ?></span>
                            <span class="d-block">
                                <?php if ($a->estPremiereAffectation()): ?>
                                    <?= $a->getDemandeId() !== null ? 'Inscription en ligne validée' : 'Dossier créé' ?> : suivi(e) par <strong><?= e($a->getNouveauNom()) ?></strong>
                                <?php else: ?>
                                    <?= e($a->getAncienNom()) ?> <i class="bi bi-arrow-right" aria-hidden="true"></i><span class="visually-hidden">vers</span>
                                    <strong><?= e($a->getNouveauNom()) ?></strong>
                                <?php endif; ?>
                            </span>
                            <span class="d-block small text-body-secondary">par <?= e($a->getEffectueeParNom()) ?></span>
                            <?php if ($estChef && $a->getDemandeId() !== null): ?>
                                <a href="<?= e(url('demandes/voir', ['id' => $a->getDemandeId()])) ?>" class="small">
                                    <i class="bi bi-envelope-open me-1" aria-hidden="true"></i>Suite à une demande du patient
                                </a>
                            <?php endif; ?>
                            <?php if ($estChef && $a->getNote() !== null): ?>
                                <span class="d-block small note-interne texte-multiligne"><i class="bi bi-lock me-1" aria-hidden="true"></i>Note interne : <?= e($a->getNote()) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>

    <?php if ($estChef): ?>
        <div class="col-lg-6">
            <section class="carte h-100">
                <h2 class="h5 mb-1"><i class="bi bi-envelope text-primary me-1" aria-hidden="true"></i> Demandes du patient</h2>
                <p class="small text-body-secondary mb-3"><i class="bi bi-lock me-1" aria-hidden="true"></i>Confidentiel : visible par vous seul(e), jamais par les nutritionnistes.</p>
                <?php if ($demandesPatient === []): ?>
                    <p class="text-body-secondary mb-0">Ce patient n'a envoyé aucune demande.</p>
                <?php else: ?>
                    <ul class="liste-programmes">
                        <?php foreach ($demandesPatient as $d): ?>
                            <li>
                                <span>
                                    <a href="<?= e(url('demandes/voir', ['id' => $d->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($d->getLibelleType()) ?></a>
                                    <span class="d-block small text-body-secondary">Envoyée le <?= e(Format::date(substr($d->getDateCreation(), 0, 10))) ?></span>
                                </span>
                                <span class="badge badge-etat <?= e($d->getClasseStatut()) ?>"><?= e($d->getLibelleStatut()) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</div>

<?php if ($estChef): ?>
    <!-- Réaffectation (chef) : choix d'un autre nutritionniste actif -->
    <div class="modal fade" id="modalReaffecter" tabindex="-1" aria-labelledby="modalReaffecterTitre" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= e(url('patients/reaffecter', ['id' => $p->getId()])) ?>" class="modal-content">
                <?= Csrf::champ() ?>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="modalReaffecterTitre"><?= $sansNutritionniste ? 'Affecter' : 'Réaffecter' ?> <?= e($p->getNomComplet()) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <label for="nutritionniste_id" class="form-label">Nouveau nutritionniste <span class="obligatoire" aria-hidden="true">*</span></label>
                    <select class="form-select" id="nutritionniste_id" name="nutritionniste_id" required>
                        <?php foreach ($nutritionnistes as $n): ?>
                            <?php if ($n->getId() !== $p->getNutritionnisteId()): ?>
                                <option value="<?= e((string) $n->getId()) ?>"><?= e($n->getNomComplet()) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <label for="note" class="form-label mt-3">Note interne <span class="small text-body-secondary">(facultative)</span></label>
                    <textarea class="form-control" id="note" name="note" rows="3" maxlength="1000"
                              placeholder="Par exemple : rééquilibrage de la charge de travail" aria-describedby="aideNote"></textarea>
                    <div id="aideNote" class="form-text">Visible par vous seul(e), dans l'historique des nutritionnistes de ce dossier.</div>
                    <?php if ($changementEnAttente !== null): ?>
                        <div class="alert alert-info small mt-3 mb-0">
                            Ce patient a une demande de changement en attente.
                            <a href="<?= e(url('demandes/voir', ['id' => $changementEnAttente->getId()])) ?>">Traiter la demande</a> lui envoie aussi votre réponse ;
                            une réaffectation directe laisse la demande en attente.
                        </div>
                    <?php endif; ?>
                    <p class="small text-body-secondary mt-3 mb-0">
                        <?php if ($sansNutritionniste): ?>
                            Le nutritionniste choisi aura accès au dossier et pourra préparer un programme.
                        <?php else: ?>
                            Le nouveau nutritionniste aura accès à tout le dossier, programmes passés compris ;
                            <?= e($referent?->getNomComplet() ?? 'l\'ancien nutritionniste') ?> n'y aura plus accès.
                        <?php endif; ?>
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary"><?= $sansNutritionniste ? 'Confirmer l\'affectation' : 'Confirmer la réaffectation' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
