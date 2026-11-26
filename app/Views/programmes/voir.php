<?php
/**
 * Éditeur de programme : en-tête (patient, dates, statut, objectifs, actions),
 * navigation par semaine, grille jours × types de repas, fenêtres d'édition.
 *
 * La grille elle-même est dessinée par assets/js/programme-editeur.js à partir des
 * données de la semaine ($donneesSemaine, placées dans la page au format JSON) :
 * le même code sert à l'affichage initial et après chaque modification.
 *
 * Variables : $programme, $patient, $semaines, $numero, $donneesSemaine,
 *             $retours (RetourProgramme[] par tour), $dernierRetour (?RetourProgramme),
 *             $raisonNonProposable (?string : pourquoi « Proposer » est impossible),
 *             $categories, $choixPortions, $estChef.
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\Programme;
use App\Models\RepasProgramme;

$pr = $programme;
$id = $pr->getId();
$modifiable = $pr->estModifiable();
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    [$estChef ? 'Tous les patients' : 'Mes patients', 'patients/liste'],
    [$patient->getNomComplet(), 'patients/voir', ['id' => $patient->getId()]],
    [$pr->getTitre(), null],
];
$objectifs = [['energie', 'kcal', 'Énergie'], ['proteines', 'g', 'Protéines'], ['glucides', 'g', 'Glucides'], ['lipides', 'g', 'Lipides']];
$aObjectif = array_filter($pr->getObjectifs(), fn ($v) => $v !== null) !== [];

// Phase 8C : le nutritionniste PROPOSE ; seul le patient accepte (le programme devient alors actif).
$statut = $pr->getStatut();
$messageProposition = ($statut === Programme::STATUT_A_REVOIR ? 'Proposer de nouveau' : 'Proposer') . ' « ' . $pr->getTitre() . ' » à '
    . $patient->getNomComplet() . ' ? Le patient pourra le consulter, signaler des plats, puis l\'accepter ou demander des modifications. '
    . 'Tant qu\'il n\'a pas répondu, le programme sera en lecture seule.';
?>
<!-- En-tête du programme -->
<section class="carte entete-programme mb-3">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h1 class="titre-page mb-0"><?= e($pr->getTitre()) ?></h1>
                <span class="badge badge-etat badge-programme-<?= e($pr->getStatut()) ?>"><?= e($pr->getLibelleStatut()) ?></span>
            </div>
            <p class="mb-1">
                <i class="bi bi-person text-primary me-1" aria-hidden="true"></i>
                <a href="<?= e(url('patients/voir', ['id' => $patient->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($patient->getNomComplet()) ?></a>
                <span class="text-body-secondary mx-1">·</span>
                <i class="bi bi-calendar-range text-primary me-1" aria-hidden="true"></i>
                Du <?= e(Format::dateLongue($pr->getDateDebut())) ?> au <?= e(Format::dateLongue($pr->getDateFin())) ?>
                <span class="text-body-secondary">(<?= e((string) $pr->getNbJours()) ?> jours, <?= e((string) $pr->getNbSemaines()) ?> semaine<?= $pr->getNbSemaines() > 1 ? 's' : '' ?>)</span>
            </p>
            <p class="small text-body-secondary mb-0">Élaboré par <?= e($pr->getAuteurNom()) ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($statut === Programme::STATUT_BROUILLON || $statut === Programme::STATUT_A_REVOIR): ?>
                <?php if ($raisonNonProposable === null): ?>
                    <?php // Phase 8D : la confirmation (avec le résumé des repas en conflit, RG27) est affichée par programme-proposition.js. ?>
                    <form method="post" action="<?= e(url('programmes/proposer', ['id' => $id])) ?>" class="m-0" id="formProposer"
                          data-message="<?= e($messageProposition) ?>"
                          data-url-conflits="<?= e(url('programmes/conflits-json', ['id' => $id])) ?>"
                          data-bouton="<?= $statut === Programme::STATUT_A_REVOIR ? 'Proposer à nouveau' : 'Proposer au patient' ?>">
                        <?= Csrf::champ() ?>
                        <input type="hidden" name="confirmer_conflits" value="0" id="confirmerConflits">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send me-1" aria-hidden="true"></i> <?= $statut === Programme::STATUT_A_REVOIR ? 'Proposer à nouveau' : 'Proposer au patient' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <span class="d-inline-block" tabindex="0" title="<?= e($raisonNonProposable) ?>">
                        <button type="button" class="btn btn-primary" disabled>
                            <i class="bi bi-send me-1" aria-hidden="true"></i> <?= $statut === Programme::STATUT_A_REVOIR ? 'Proposer à nouveau' : 'Proposer au patient' ?>
                        </button>
                    </span>
                <?php endif; ?>
            <?php elseif ($statut === Programme::STATUT_PROPOSE): ?>
                <form method="post" action="<?= e(url('programmes/retirer-proposition', ['id' => $id])) ?>" class="m-0"
                      data-confirmation="Retirer la proposition « <?= e($pr->getTitre()) ?> » ? Le patient ne la verra plus et le programme redeviendra un brouillon modifiable. Une nouvelle proposition sera nécessaire."
                      data-confirmation-bouton="Retirer la proposition" data-confirmation-style="danger">
                    <?= Csrf::champ() ?>
                    <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Retirer la proposition</button>
                </form>
            <?php elseif ($statut === Programme::STATUT_ACTIF): ?>
                <form method="post" action="<?= e(url('programmes/terminer', ['id' => $id])) ?>" class="m-0"
                      data-confirmation="Terminer « <?= e($pr->getTitre()) ?> » dès maintenant ? Il rejoindra l'historique et ne pourra plus être modifié."
                      data-confirmation-bouton="Terminer le programme" data-confirmation-style="danger">
                    <?= Csrf::champ() ?>
                    <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-stop-circle me-1" aria-hidden="true"></i> Terminer</button>
                </form>
            <?php endif; ?>
            <?php if ($modifiable): ?>
                <a href="<?= e(url('programmes/modifier', ['id' => $id])) ?>" class="btn btn-outline-primary">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i> Modifier les infos
                </a>
            <?php endif; ?>
            <?php if ($pr->estSupprimable()): ?>
                <form method="post" action="<?= e(url('programmes/supprimer', ['id' => $id])) ?>" class="m-0"
                      data-confirmation="Êtes-vous sûr de vouloir supprimer le programme « <?= e($pr->getTitre()) ?> » et tous ses repas ? Cette action est définitive (les retours du patient restent dans son dossier)."
                      data-confirmation-bouton="Supprimer" data-confirmation-style="danger">
                    <?= Csrf::champ() ?>
                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i> Supprimer</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="objectifs-programme mt-3">
        <span class="small fw-semibold text-body-secondary me-1">Objectifs par jour :</span>
        <?php if (!$aObjectif): ?>
            <span class="small text-body-secondary">aucun (les totaux sont affichés sans comparaison)</span>
        <?php else: ?>
            <?php foreach ($objectifs as [$code, $unite, $libelle]): ?>
                <?php if ($pr->getObjectif($code) !== null): ?>
                    <span class="pastille-objectif"><?= e($libelle) ?> <strong><?= e(Format::quantite($pr->getObjectif($code), $unite)) ?></strong></span>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php if ($pr->getRemarques() !== null): ?>
        <p class="small mb-0 mt-2 texte-multiligne"><i class="bi bi-chat-left-text text-primary me-1" aria-hidden="true"></i><?= e($pr->getRemarques()) ?></p>
    <?php endif; ?>
    <?php if ($patient->aDesExclusions()): ?>
        <div class="small mt-2 text-warning-emphasis">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><strong>Allergies et aliments à éviter</strong>
            <span class="text-body">— les recettes qui en contiennent sont signalées dans la grille.</span>
            <div class="mt-1">
                <?php
                $exclusions = $patient->getExclusions();
                $avecDeclarant = false;
                $autresPrecisions = $patient->getAllergies();
                require RACINE . '/app/Views/partials/exclusions_lecture.php';
                ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($statut === Programme::STATUT_TERMINE): ?>
        <p class="small mb-0 mt-2 text-body-secondary"><i class="bi bi-lock me-1" aria-hidden="true"></i>Programme terminé : affiché en lecture seule (historique).</p>
    <?php endif; ?>

    <?php // Phase 8C : bandeau d'état de la proposition ?>
    <?php if ($statut === Programme::STATUT_PROPOSE): ?>
        <div class="bandeau-etat-programme bandeau-etat-propose mt-3" role="status">
            <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
            <strong>En attente de la réponse du patient</strong> depuis le <?= e(Format::dateHeure($pr->getDateProposition())) ?>
            (proposition n° <?= e((string) $pr->getNumeroTour()) ?>).
            Le programme est en lecture seule : pour le modifier, retirez d'abord la proposition.
        </div>
    <?php elseif ($statut === Programme::STATUT_A_REVOIR): ?>
        <div class="bandeau-etat-programme bandeau-etat-a-revoir mt-3" role="status">
            <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>
            <strong>À revoir : le patient a demandé des modifications</strong>
            <?php if ($dernierRetour !== null): ?> le <?= e(Format::dateHeure($dernierRetour->getDateRetour())) ?><?php endif; ?>.
            Corrigez le programme (les plats signalés sont mis en évidence), puis proposez-le de nouveau.
        </div>
    <?php elseif ($statut === Programme::STATUT_BROUILLON): ?>
        <p class="small mb-0 mt-3 text-body-secondary">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Brouillon : le patient ne le voit pas.
            Une fois la grille prête, proposez-le au patient ; il deviendra actif quand le patient l'aura accepté.
            <?php if ($raisonNonProposable !== null): ?><br><span class="text-warning-emphasis"><?= e($raisonNonProposable) ?></span><?php endif; ?>
        </p>
    <?php elseif ($pr->getDateAcceptation() !== null): ?>
        <p class="small mb-0 mt-2 text-body-secondary">
            <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Accepté par le patient le <?= e(Format::dateHeure($pr->getDateAcceptation())) ?>.
        </p>
    <?php endif; ?>
</section>

<?php if ($statut === Programme::STATUT_A_REVOIR && $dernierRetour !== null): ?>
    <!-- Phase 8C : retours du patient (dernière demande de modifications) -->
    <section class="carte panneau-retours mb-3" aria-labelledby="titreRetours">
        <h2 class="h6" id="titreRetours">
            <i class="bi bi-chat-square-quote text-primary me-1" aria-hidden="true"></i>
            Retours du patient — proposition n° <?= e((string) $dernierRetour->getNumeroTour()) ?>, le <?= e(Format::dateHeure($dernierRetour->getDateRetour())) ?>
        </h2>
        <?php if ($dernierRetour->getCommentaire() !== null): ?>
            <blockquote class="commentaire-patient texte-multiligne mb-2"><?= e($dernierRetour->getCommentaire()) ?></blockquote>
        <?php endif; ?>
        <?php if ($dernierRetour->getAvis() === []): ?>
            <p class="small text-body-secondary mb-0">Aucun plat signalé.</p>
        <?php else: ?>
            <ul class="liste-avis mb-0">
                <?php foreach ($dernierRetour->getAvis() as $avis): ?>
                    <li>
                        <i class="bi bi-hand-thumbs-down-fill text-warning me-1" aria-hidden="true"></i>
                        <strong><?= e($avis->getRecetteNom()) ?></strong>
                        — <?= e($avis->getLibelleType()) ?> du <?= e(Format::dateLongue($avis->getDateRepas())) ?> :
                        <?= e($avis->getTexteMotif()) ?>
                        <?php if ($avis->estRepasRetire()): ?>
                            <span class="badge text-bg-light border ms-1">repas retiré depuis</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php $ongletActif = 'grille'; require __DIR__ . '/_onglets.php'; ?>

<!-- Navigation par semaine -->
<div class="barre-semaines carte mb-3">
    <button type="button" class="btn btn-outline-secondary" id="semainePrecedente">
        <i class="bi bi-chevron-left" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Semaine précédente</span>
    </button>
    <label for="choixSemaine" class="visually-hidden">Semaine affichée</label>
    <select class="form-select" id="choixSemaine">
        <?php foreach ($semaines as $s): ?>
            <option value="<?= e((string) $s['numero']) ?>" <?= $s['numero'] === $numero ? 'selected' : '' ?>><?= e($s['libelle']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="button" class="btn btn-outline-secondary" id="semaineSuivante">
        <span class="d-none d-sm-inline me-1">Semaine suivante</span><i class="bi bi-chevron-right" aria-hidden="true"></i>
    </button>
    <?php if ($modifiable && count($semaines) > 1): ?>
        <button type="button" class="btn btn-outline-primary ms-lg-auto" id="ouvrirCopieSemaine">
            <i class="bi bi-copy me-1" aria-hidden="true"></i> Copier cette semaine vers…
        </button>
    <?php endif; ?>
</div>

<p class="legende-niveaux small text-body-secondary mb-2" aria-label="Légende des couleurs">
    <span><span class="puce-niveau puce-vert" aria-hidden="true"></span> écart à l'objectif ≤ 10 %</span>
    <span><span class="puce-niveau puce-orange" aria-hidden="true"></span> ≤ 20 %</span>
    <span><span class="puce-niveau puce-rouge" aria-hidden="true"></span> &gt; 20 %</span>
    <span><i class="bi bi-lock-fill" aria-hidden="true"></i> repas déjà suivi par le patient : verrouillé</span>
    <?php if ($statut === Programme::STATUT_A_REVOIR): ?>
        <span><i class="bi bi-hand-thumbs-down-fill text-warning" aria-hidden="true"></i> plat signalé par le patient</span>
    <?php endif; ?>
</p>

<div id="grilleProgramme" class="grille-programme" aria-live="polite"
     data-url-semaine="<?= e(url('programmes/semaine-json', ['id' => $id])) ?>"
     data-url-recettes="<?= e(url('programmes/recettes-json', ['id' => $id])) ?>"
     data-url-ajouter="<?= e(url('programmes/ajouter-repas-json', ['id' => $id])) ?>"
     data-url-modifier-repas="<?= e(url('programmes/modifier-repas-json')) ?>"
     data-url-retirer-repas="<?= e(url('programmes/retirer-repas-json')) ?>"
     data-url-copier-jour="<?= e(url('programmes/copier-jour-json', ['id' => $id])) ?>"
     data-url-copier-semaine="<?= e(url('programmes/copier-semaine-json', ['id' => $id])) ?>"
     data-url-vider-jour="<?= e(url('programmes/vider-jour-json', ['id' => $id])) ?>"
     data-jeton="<?= e(Csrf::jeton()) ?>">
</div>
<noscript><div class="alert alert-warning mt-3">L'éditeur de programme nécessite JavaScript. Activez-le dans votre navigateur.</div></noscript>
<?php
// Données initiales de la semaine. JSON_HEX_* : aucun « < », « > », « & » ou guillemet ne peut
// refermer la balise <script> (protection contre l'injection de code).
?>
<script type="application/json" id="donneesSemaine"><?= json_encode($donneesSemaine, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<!-- Phase 8C : historique des propositions (une ligne par réponse du patient) -->
<section class="carte mt-3" aria-labelledby="titreHistoriquePropositions">
    <h2 class="h6" id="titreHistoriquePropositions"><i class="bi bi-clock-history text-primary me-1" aria-hidden="true"></i>Historique des propositions</h2>
    <?php if ($retours === []): ?>
        <p class="small text-body-secondary mb-0">
            <?php if ($pr->getNumeroTour() === 0): ?>
                Ce programme n'a pas encore été proposé au patient.
            <?php else: ?>
                Le patient n'a pas encore répondu.
            <?php endif; ?>
        </p>
    <?php else: ?>
        <ol class="historique-propositions small mb-0">
            <?php foreach ($retours as $retour): ?>
                <li>
                    <strong>Proposition n° <?= e((string) $retour->getNumeroTour()) ?></strong> —
                    <span class="badge <?= $retour->estAcceptation() ? 'text-bg-success' : 'text-bg-warning' ?>"><?= e($retour->getLibelleDecision()) ?></span>
                    le <?= e(Format::dateHeure($retour->getDateRetour())) ?>
                    <?php if ($retour->getAvis() !== []): ?>
                        · <?= e((string) count($retour->getAvis())) ?> plat<?= count($retour->getAvis()) > 1 ? 's' : '' ?> signalé<?= count($retour->getAvis()) > 1 ? 's' : '' ?> :
                        <?= e(implode(' ; ', array_map(fn ($a) => $a->getRecetteNom() . ' (' . mb_strtolower($a->getTexteMotif()) . ')', $retour->getAvis()))) ?>
                    <?php endif; ?>
                    <?php if ($retour->getCommentaire() !== null): ?>
                        <br><span class="text-body-secondary texte-multiligne">« <?= e($retour->getCommentaire()) ?> »</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            <?php if ($statut === Programme::STATUT_PROPOSE): ?>
                <li><strong>Proposition n° <?= e((string) $pr->getNumeroTour()) ?></strong> — en attente de réponse depuis le <?= e(Format::dateHeure($pr->getDateProposition())) ?></li>
            <?php endif; ?>
        </ol>
    <?php endif; ?>
</section>

<?php if ($modifiable): ?>
    <!-- Fenêtre « Ajouter une recette » -->
    <div class="modal fade" id="modalAjout" tabindex="-1" aria-labelledby="modalAjoutTitre" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5" id="modalAjoutTitre">Ajouter une recette</h2>
                        <p class="small text-body-secondary mb-0" id="ajoutContexte"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <form id="formRechercheRecettes" class="row g-2 mb-3" role="search">
                        <div class="col-md-6">
                            <label for="rechercheRecette" class="form-label">Nom de la recette</label>
                            <input type="search" class="form-control" id="rechercheRecette" data-critere="q" placeholder="Ex. : chorba, couscous…" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label for="rechercheCategorie" class="form-label">Catégorie</label>
                            <select class="form-select" id="rechercheCategorie" data-critere="categorie">
                                <option value="">Toutes</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= e((string) $c->getId()) ?>"><?= e($c->getNom()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="rechercheEnergieMax" class="form-label">Énergie max. / portion</label>
                            <div class="input-group">
                                <input type="text" inputmode="decimal" class="form-control" id="rechercheEnergieMax" data-critere="energie_max" placeholder="Ex. : 500">
                                <span class="input-group-text">kcal</span>
                            </div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="rechercheProteinesMin" class="form-label">Protéines min. / portion</label>
                            <div class="input-group">
                                <input type="text" inputmode="decimal" class="form-control" id="rechercheProteinesMin" data-critere="proteines_min" placeholder="Ex. : 20">
                                <span class="input-group-text">g</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="ajoutPortions" class="form-label">Portions pour le patient</label>
                            <select class="form-select" id="ajoutPortions">
                                <?php foreach ($choixPortions as $p): ?>
                                    <option value="<?= e((string) $p) ?>" <?= $p === 1.0 ? 'selected' : '' ?>><?= e(Format::nombre($p, floor($p) === $p ? 0 : 1)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($patient->getExclusions() !== []): ?>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="rechercheExclure" data-critere="exclure" value="1" checked>
                                    <label class="form-check-label" for="rechercheExclure">
                                        Exclure les recettes contenant les exclusions de <?= e($patient->getPrenom()) ?>
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <button class="btn btn-link btn-sm px-0" type="button" data-bs-toggle="collapse" data-bs-target="#criteresSupplementaires"
                                    aria-expanded="false" aria-controls="criteresSupplementaires">
                                <i class="bi bi-sliders me-1" aria-hidden="true"></i>Plus de critères par portion
                            </button>
                        </div>
                        <div class="collapse col-12" id="criteresSupplementaires">
                            <div class="row g-2">
                                <?php foreach ([['energie_min', 'Énergie min.', 'kcal'], ['lipides_max', 'Lipides max.', 'g'], ['glucides_max', 'Glucides max.', 'g'],
                                                ['sucres_max', 'Sucres max.', 'g'], ['sel_max', 'Sel max.', 'g'], ['fibres_min', 'Fibres min.', 'g']] as [$champ, $libelle, $unite]): ?>
                                    <div class="col-6 col-md-4">
                                        <label for="recherche_<?= e($champ) ?>" class="form-label small mb-1"><?= e($libelle) ?></label>
                                        <div class="input-group input-group-sm">
                                            <input type="text" inputmode="decimal" class="form-control" id="recherche_<?= e($champ) ?>" data-critere="<?= e($champ) ?>">
                                            <span class="input-group-text"><?= e($unite) ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </form>
                    <p class="small text-body-secondary mb-2">Valeurs <strong>par portion</strong> de recette : énergie · protéines · glucides · lipides.</p>
                    <div id="resultatsRecettes" class="liste-recettes-ajout" aria-live="polite"></div>
                </div>
                <div class="modal-footer justify-content-between">
                    <a class="btn btn-link px-0" href="<?= e(url('recherche/repas', ['programme' => $id])) ?>">
                        <i class="bi bi-search me-1" aria-hidden="true"></i>Recherche avancée
                    </a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Fenêtre « Modifier les portions / la remarque » d'un repas -->
    <div class="modal fade" id="modalRepas" tabindex="-1" aria-labelledby="modalRepasTitre" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="formRepas">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5" id="modalRepasTitre">Modifier le repas</h2>
                        <p class="small text-body-secondary mb-0" id="repasContexte"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <label for="repasPortions" class="form-label">Portions pour le patient <span class="obligatoire" aria-hidden="true">*</span></label>
                    <select class="form-select mb-3" id="repasPortions" required>
                        <?php foreach ($choixPortions as $p): ?>
                            <option value="<?= e((string) $p) ?>"><?= e(Format::nombre($p, floor($p) === $p ? 0 : 1)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="repasRemarque" class="form-label">Remarque pour le patient</label>
                    <input type="text" class="form-control" id="repasRemarque" maxlength="<?= e((string) RepasProgramme::REMARQUE_LONGUEUR_MAX) ?>"
                           placeholder="Ex. : sans pain, sauce à part…">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Fenêtre « Copier ce jour vers… » -->
    <div class="modal fade" id="modalCopieJour" tabindex="-1" aria-labelledby="modalCopieJourTitre" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <form class="modal-content" id="formCopieJour">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5" id="modalCopieJourTitre">Copier un jour</h2>
                        <p class="small text-body-secondary mb-0" id="copieJourContexte"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Mode de copie</legend>
                        <?php foreach (Programme::MODES as $mode => $libelle): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="mode" id="copieJourMode-<?= e($mode) ?>" value="<?= e($mode) ?>" <?= $mode === Programme::MODE_AJOUTER ? 'checked' : '' ?>>
                                <label class="form-check-label" for="copieJourMode-<?= e($mode) ?>"><?= e($libelle) ?></label>
                            </div>
                        <?php endforeach; ?>
                        <p class="small text-body-secondary mt-1 mb-0">En mode « ajouter », une recette déjà présente dans la case cible n'est pas copiée. En mode « remplacer », les repas déjà suivis par le patient sont conservés.</p>
                    </fieldset>
                    <fieldset>
                        <legend class="form-label fs-6">Dates cibles <span class="obligatoire" aria-hidden="true">*</span></legend>
                        <?php foreach ($semaines as $s): ?>
                            <p class="small fw-semibold mb-1 mt-2"><?= e($s['libelle']) ?></p>
                            <div class="dates-cibles">
                                <?php for ($d = new DateTimeImmutable($s['debut']); $d->format('Y-m-d') <= $s['fin']; $d = $d->modify('+1 day')): ?>
                                    <?php $valeurDate = $d->format('Y-m-d'); ?>
                                    <input type="checkbox" class="btn-check" name="cibles[]" value="<?= e($valeurDate) ?>" id="cible-<?= e($valeurDate) ?>" autocomplete="off">
                                    <label class="btn btn-outline-primary btn-sm" for="cible-<?= e($valeurDate) ?>"><?= e(Format::majuscule(mb_substr(Format::JOURS[(int) $d->format('N')], 0, 3)) . '. ' . $d->format('d/m')) ?></label>
                                <?php endfor; ?>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Copier</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Fenêtre « Copier cette semaine vers… » -->
    <div class="modal fade" id="modalCopieSemaine" tabindex="-1" aria-labelledby="modalCopieSemaineTitre" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="formCopieSemaine">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5" id="modalCopieSemaineTitre">Copier une semaine</h2>
                        <p class="small text-body-secondary mb-0" id="copieSemaineContexte"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <label for="semaineCible" class="form-label">Vers la semaine <span class="obligatoire" aria-hidden="true">*</span></label>
                    <select class="form-select mb-3" id="semaineCible" required>
                        <?php foreach ($semaines as $s): ?>
                            <option value="<?= e((string) $s['numero']) ?>"><?= e($s['libelle']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <fieldset>
                        <legend class="form-label fs-6">Mode de copie</legend>
                        <?php foreach (Programme::MODES as $mode => $libelle): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="mode" id="copieSemaineMode-<?= e($mode) ?>" value="<?= e($mode) ?>" <?= $mode === Programme::MODE_AJOUTER ? 'checked' : '' ?>>
                                <label class="form-check-label" for="copieSemaineMode-<?= e($mode) ?>"><?= e($libelle) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="small text-body-secondary mt-2 mb-0">Chaque jour est copié sur le jour correspondant (1er jour → 1er jour…). Les jours situés après la fin du programme sont ignorés. Les repas déjà suivis par le patient ne sont jamais remplacés.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Copier la semaine</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php
// Phase 8D (RG27) : fenêtre rouge de confirmation pour une recette qui contient un allergène du patient,
// et fenêtre de proposition avec le résumé des repas en conflit. Les textes sont remplis par
// le JavaScript avec textContent.
require RACINE . '/app/Views/partials/modal_allergie.php';
?>
<div class="modal fade" id="modalProposition" tabindex="-1" aria-labelledby="modalPropositionTitre" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="modalPropositionTitre">
                    <i class="bi bi-send me-1" aria-hidden="true"></i> Proposer au patient
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p id="propositionMessage"></p>
                <div id="propositionConflits" hidden>
                    <p class="fw-semibold mb-2" id="propositionConflitsTitre"></p>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle small mb-2">
                            <thead>
                            <tr><th scope="col">Date</th><th scope="col">Repas</th><th scope="col">Plat</th><th scope="col">Aliment exclu</th></tr>
                            </thead>
                            <tbody id="propositionConflitsLignes"></tbody>
                        </table>
                    </div>
                    <div class="form-check" id="propositionVerification" hidden>
                        <input class="form-check-input" type="checkbox" id="propositionVerifie">
                        <label class="form-check-label fw-semibold" for="propositionVerifie">J'ai vérifié ces repas : je propose quand même ce programme.</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary" id="propositionValider">Proposer au patient</button>
            </div>
        </div>
    </div>
</div>

<!-- Messages de l'éditeur (toasts Bootstrap) -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="zoneToasts" aria-live="polite" aria-atomic="false"></div>
