<?php
/**
 * Dossier patient : identité (âge calculé, IMC), informations nutritionnelles,
 * allergies mises en évidence, notes, programme actif, brouillons et historique des programmes.
 * Variables : $patient, $referent (?Nutritionniste), $estChef, $nutritionnistes (chef : pour la réaffectation),
 *             $programmeActif (?Programme), $tauxActif (?float, RG13), $brouillons (Programme[]),
 *             $historique (Programme[]), $tauxHistorique (identifiant du programme => taux d'adhésion).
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
                <span>Suivi(e) par <?= e($referent?->getNomComplet() ?? Format::INCONNU) ?></span>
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
        <?php if ($estChef): ?>
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalReaffecter">
                <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Réaffecter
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

<?php if ($p->getAllergies() !== null): ?>
    <div class="alert alert-warning d-flex gap-2" role="note">
        <i class="bi bi-exclamation-triangle-fill fs-5" aria-hidden="true"></i>
        <div>
            <strong>Allergies ou aliments à éviter</strong>
            <div class="texte-multiligne"><?= e($p->getAllergies()) ?></div>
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
                <dd><?= e(Format::date(substr((string) $p->getDateCreation(), 0, 10))) ?></dd>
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
                <dd><?= e($p->getTailleCm() === null ? Format::INCONNU : Format::quantite($p->getTailleCm(), 'cm')) ?></dd>
                <dt>Poids</dt>
                <dd><?= e($p->getPoidsKg() === null ? Format::INCONNU : Format::quantite($p->getPoidsKg(), 'kg')) ?></dd>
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
                <dd><?= e($p->getNiveauActivite() === null ? Format::INCONNU : Patient::NIVEAUX_ACTIVITE[$p->getNiveauActivite()]) ?></dd>
                <dt>Objectif</dt>
                <dd><?= e($p->getObjectif() === null ? Format::INCONNU : Patient::OBJECTIFS[$p->getObjectif()]) ?></dd>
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
                <a href="<?= e(url('programmes/creer', ['patient' => $p->getId()])) ?>" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Nouveau programme
                </a>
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
                    <i class="bi bi-calendar2-x etat-vide-icone" aria-hidden="true"></i>
                    <p class="text-body-secondary mb-0">Aucun programme actif pour ce patient.</p>
                </div>
            <?php endif; ?>
            <?php if ($brouillons !== []): ?>
                <h3 class="h6 mt-3 mb-2">En préparation (brouillons)</h3>
                <ul class="liste-programmes">
                    <?php foreach ($brouillons as $b): ?>
                        <li>
                            <span>
                                <a href="<?= e(url('programmes/voir', ['id' => $b->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($b->getTitre()) ?></a>
                                <span class="d-block small text-body-secondary">Du <?= e(Format::date($b->getDateDebut())) ?> au <?= e(Format::date($b->getDateFin())) ?></span>
                            </span>
                            <span class="badge badge-etat badge-programme-brouillon">Brouillon</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-clock-history text-primary me-1" aria-hidden="true"></i> Historique des programmes</h2>
            <?php if ($historique === []): ?>
                <div class="etat-vide py-3">
                    <i class="bi bi-archive etat-vide-icone" aria-hidden="true"></i>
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
</div>

<?php if ($estChef): ?>
    <!-- Réaffectation (chef) : choix d'un autre nutritionniste actif -->
    <div class="modal fade" id="modalReaffecter" tabindex="-1" aria-labelledby="modalReaffecterTitre" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= e(url('patients/reaffecter', ['id' => $p->getId()])) ?>" class="modal-content">
                <?= Csrf::champ() ?>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="modalReaffecterTitre">Réaffecter <?= e($p->getNomComplet()) ?></h2>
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
                    <p class="small text-body-secondary mt-3 mb-0">
                        Le nouveau nutritionniste aura accès à tout le dossier, programmes passés compris ;
                        <?= e($referent?->getNomComplet() ?? 'l\'ancien nutritionniste') ?> n'y aura plus accès.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Confirmer la réaffectation</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
