<?php
/**
 * « Rechercher un repas » : recettes filtrées sur leurs apports par portion (§3.4).
 * Variables : $resultats (Recette::rechercherParCriteres()), $total, $criteres (critères retenus),
 *             $saisie ($_GET, pour réafficher les champs), $erreurs, $tri, $categories, $unites,
 *             $programmes (Programme[] modifiables), $programmePreselectionne, $choixPortions, $pagination,
 *             phase 8D : $patientPreselectionne, $exclure (case cochée), $conflitsParPatient
 *             (patient => recette => [niveau, textes] : aliments exclus contenus dans les recettes de la page).
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\Recette;
use App\Models\RepasProgramme;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Rechercher un repas', null]];
$scripts = ['js/confirmation-allergie.js', 'js/recherche-repas.js'];

// Champs des critères par portion : [nom du champ, libellé, unité, exemple].
$champsCriteres = [
    ['energie_min', 'Énergie min.', 'kcal', '300'],
    ['energie_max', 'Énergie max.', 'kcal', '600'],
    ['proteines_min', 'Protéines min.', 'g', '20'],
    ['lipides_max', 'Lipides max.', 'g', '20'],
    ['glucides_max', 'Glucides max.', 'g', '80'],
    ['sucres_max', 'Sucres max.', 'g', '10'],
    ['sel_max', 'Sel max.', 'g', '2'],
    ['fibres_min', 'Fibres min.', 'g', '5'],
];
// Colonnes du tableau des résultats : [code du nutriment, libellé].
$colonnes = [
    ['energie', 'Énergie'], ['proteines', 'Protéines'], ['glucides', 'Glucides'], ['sucres', 'dont sucres'],
    ['lipides', 'Lipides'], ['fibres', 'Fibres'], ['sel', 'Sel'],
];

// Nutriments filtrés (mis en évidence dans les résultats) et rappel du critère : « ≤ 600 kcal ».
$filtres = [];
foreach (Recette::CRITERES as $cle => [$code, $operateur]) {
    if (isset($criteres[$cle])) {
        $filtres[$code][] = ($operateur === '>=' ? '≥ ' : '≤ ') . Format::valeur($criteres[$cle], $unites[$code] ?? 'g');
    }
}
$saisieDe = fn (string $champ): string => trim((string) ($saisie[$champ] ?? ''));
$rechercheActive = $filtres !== [] || $saisieDe('q') !== '' || isset($criteres['categorie_id']) || isset($criteres['origine']);
?>
<div class="mb-3">
    <h1 class="titre-page mb-1">Rechercher un repas</h1>
    <p class="text-body-secondary mb-0">Trouvez les recettes qui respectent des critères nutritionnels. Toutes les valeurs sont calculées <strong>pour une portion</strong> de recette.</p>
</div>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search" novalidate>
    <input type="hidden" name="route" value="recherche/repas">
    <?php if ($programmePreselectionne !== null): ?>
        <input type="hidden" name="programme" value="<?= e((string) $programmePreselectionne) ?>">
    <?php endif; ?>
    <?php if ($patientPreselectionne !== null && $patientPreselectionne->getExclusions() !== []): ?>
        <?php // Phase 8D : cochée par défaut ; « exclure_envoye » distingue « décochée » de « jamais envoyée ». ?>
        <input type="hidden" name="exclure_envoye" value="1">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="exclure" name="exclure" value="1" <?= $exclure ? 'checked' : '' ?>>
            <label class="form-check-label" for="exclure">
                Exclure les recettes contenant les exclusions de <?= e($patientPreselectionne->getPrenom()) ?>
                <span class="small text-body-secondary">(<?= e(implode(', ', array_map(fn ($x) => $x->getNom(), $patientPreselectionne->getExclusions()))) ?>)</span>
            </label>
        </div>
    <?php endif; ?>
    <div class="row g-2 align-items-end mb-2">
        <div class="col-lg-4">
            <label for="q" class="form-label">Nom de la recette</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($saisieDe('q')) ?>" placeholder="Ex. : chorba, couscous…">
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <label for="categorie" class="form-label">Catégorie</label>
            <select class="form-select" id="categorie" name="categorie">
                <option value="">Toutes</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= e((string) $c->getId()) ?>" <?= $c->getId() === ($criteres['categorie_id'] ?? null) ? 'selected' : '' ?>><?= e($c->getNom()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="origine" class="form-label">Origine</label>
            <select class="form-select" id="origine" name="origine">
                <option value="">Toutes</option>
                <?php foreach (Recette::ORIGINES as $valeur => $libelle): ?>
                    <option value="<?= e($valeur) ?>" <?= $valeur === ($criteres['origine'] ?? null) ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-3">
            <label for="tri" class="form-label">Trier par</label>
            <select class="form-select" id="tri" name="tri">
                <?php foreach (Recette::TRIS as $valeur => $libelle): ?>
                    <option value="<?= e($valeur) ?>" <?= $valeur === $tri ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <fieldset>
        <legend class="form-label fw-semibold fs-6 mb-1">Critères par portion <span class="fw-normal text-body-secondary small">(facultatifs, combinables)</span></legend>
        <div class="row g-2">
            <?php foreach ($champsCriteres as [$champ, $libelle, $unite, $exemple]): ?>
                <div class="col-6 col-md-3 col-xl">
                    <label for="<?= e($champ) ?>" class="form-label small mb-1"><?= e($libelle) ?></label>
                    <div class="input-group input-group-sm has-validation">
                        <input type="text" inputmode="decimal" class="<?= e(classeChamp($erreurs, $champ)) ?>" id="<?= e($champ) ?>" name="<?= e($champ) ?>"
                               value="<?= e($saisieDe($champ)) ?>" placeholder="<?= e('ex. ' . $exemple) ?>" <?= decritErreur($erreurs, $champ) ?>>
                        <span class="input-group-text"><?= e($unite) ?></span>
                        <?= erreurChamp($erreurs, $champ) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i> Rechercher</button>
        <?php if ($rechercheActive || $erreurs !== []): ?>
            <a href="<?= e(url('recherche/repas', $programmePreselectionne !== null ? ['programme' => $programmePreselectionne] : [])) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Effacer les critères
            </a>
        <?php endif; ?>
    </div>
</form>

<?php if ($resultats === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'loupe'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($rechercheActive): ?>
            <h2 class="h5">Aucune recette ne respecte tous ces critères</h2>
            <p class="text-body-secondary">Assouplissez un critère (par exemple l'énergie maximale) ou effacez-les pour voir toute la bibliothèque.</p>
            <a href="<?= e(url('recherche/repas')) ?>" class="btn btn-outline-primary">Effacer les critères</a>
        <?php else: ?>
            <h2 class="h5">La bibliothèque de recettes est vide</h2>
            <p class="text-body-secondary">Créez une première recette : ses apports par portion seront calculés automatiquement.</p>
            <a href="<?= e(url('recettes/creer')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Créer une recette</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2">
        <?= e((string) $total) ?> recette<?= $total > 1 ? 's' : '' ?> trouvée<?= $total > 1 ? 's' : '' ?> — valeurs pour une portion
        <?php if ($filtres !== []): ?>· <span class="legende-critere">colonnes filtrées</span><?php endif; ?>
    </p>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 tableau-recherche">
                <thead>
                    <tr>
                        <th scope="col">Recette</th>
                        <?php foreach ($colonnes as [$code, $libelle]): ?>
                            <th scope="col" class="text-end <?= isset($filtres[$code]) ? 'critere-actif' : '' ?>">
                                <?= e($libelle) ?>
                                <?php if (isset($filtres[$code])): ?>
                                    <span class="d-block small fw-normal"><?= e(implode(' et ', $filtres[$code])) ?></span>
                                <?php endif; ?>
                            </th>
                        <?php endforeach; ?>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($resultats as $r): ?>
                        <tr>
                            <td class="cellule-recette">
                                <a href="<?= e(url('recettes/voir', ['id' => $r['id']])) ?>" class="fw-semibold text-decoration-none"><?= e($r['nom']) ?></a>
                                <span class="d-block small text-body-secondary">
                                    <?= e($r['categorie']) ?> · <?= e(Recette::ORIGINES[$r['origine']] ?? $r['origine']) ?>
                                    · <?= e((string) $r['nb_portions']) ?> portion<?= $r['nb_portions'] > 1 ? 's' : '' ?>
                                </span>
                                <?php $conflitRecette = $patientPreselectionne !== null ? ($conflitsParPatient[$patientPreselectionne->getId()][$r['id']] ?? null) : null; ?>
                                <?php if ($conflitRecette !== null): ?>
                                    <?php // Phase 8D (RG27) : avertissement pour le patient du programme choisi. ?>
                                    <span class="badge badge-conflit badge-conflit-<?= e($conflitRecette['niveau']) ?> mt-1" title="<?= e(implode("\n", $conflitRecette['textes'])) ?>">
                                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> <?= e($conflitRecette['textes'][0]) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <?php foreach ($colonnes as [$code, $libelle]): ?>
                                <td class="text-end text-nowrap <?= isset($filtres[$code]) ? 'critere-actif' : '' ?>">
                                    <?= Format::valeurHtml($r['valeurs'][$code], $unites[$code] ?? 'g') ?>
                                    <?php if (in_array($code, $r['incomplets'], true)): ?>
                                        <span class="marque-incomplet" title="Estimation incomplète : la valeur d'au moins un ingrédient est inconnue">*</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('recettes/voir', ['id' => $r['id']])) ?>" class="btn btn-sm btn-outline-secondary" title="Voir la fiche">
                                    <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Voir « <?= e($r['nom']) ?> »</span>
                                </a>
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalAjoutProgramme" title="Ajouter au programme…"
                                        data-recette-id="<?= e((string) $r['id']) ?>" data-recette-nom="<?= e($r['nom']) ?>">
                                    <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                                    <span class="visually-hidden">Ajouter « <?= e($r['nom']) ?> » au programme…</span>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="small text-body-secondary mt-2 mb-0"><span class="marque-incomplet">*</span> Estimation incomplète : la valeur d'au moins un ingrédient est inconnue (comptée pour 0). Une valeur inconnue (« — ») ne satisfait aucun critère.</p>
    <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
<?php endif; ?>

<!-- Fenêtre « Ajouter au programme… » : l'envoi passe par programmes/ajouter-repas-json (même contrôle que l'éditeur). -->
<div class="modal fade" id="modalAjoutProgramme" tabindex="-1" aria-labelledby="modalAjoutProgrammeTitre" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="formAjoutProgramme" novalidate data-jeton="<?= e(Csrf::jeton()) ?>">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5" id="modalAjoutProgrammeTitre">Ajouter au programme</h2>
                    <p class="small text-body-secondary mb-0" id="ajoutRecetteNom"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <?php if ($programmes === []): ?>
                    <div class="etat-vide py-3">
                        <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
                        <p class="mb-2">Aucun programme en cours d'élaboration ou actif pour vos patients.</p>
                        <p class="small text-body-secondary mb-3">Créez d'abord un programme depuis le dossier d'un patient.</p>
                        <a href="<?= e(url('patients/liste')) ?>" class="btn btn-outline-primary btn-sm">Voir les patients</a>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger d-none" role="alert" id="ajoutErreur"></div>
                    <input type="hidden" id="ajoutRecetteId" value="">
                    <div class="mb-3">
                        <label for="ajoutProgramme" class="form-label">Programme <span class="text-danger" aria-hidden="true">*</span></label>
                        <select class="form-select" id="ajoutProgramme" required>
                            <?php foreach ($programmes as $p): ?>
                                <option value="<?= e((string) $p->getId()) ?>"
                                        data-debut="<?= e($p->getDateDebut()) ?>" data-fin="<?= e($p->getDateFin()) ?>"
                                        data-url-ajouter="<?= e(url('programmes/ajouter-repas-json', ['id' => $p->getId()])) ?>"
                                        data-url-voir="<?= e(url('programmes/voir', ['id' => $p->getId()])) ?>"
                                        data-refus="<?= e(json_encode((object) ($refusParPatient[$p->getPatientId()] ?? []), JSON_UNESCAPED_UNICODE)) ?>"
                                        data-conflits="<?= e(json_encode((object) ($conflitsParPatient[$p->getPatientId()] ?? []), JSON_UNESCAPED_UNICODE)) ?>"
                                        <?= $p->getId() === $programmePreselectionne ? 'selected' : '' ?>>
                                    <?= e($p->getPatientNom() . ' — ' . $p->getTitre() . ' (' . $p->getLibelleStatut() . ', du '
                                        . Format::date($p->getDateDebut()) . ' au ' . Format::date($p->getDateFin()) . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Programmes en brouillon, à revoir ou actifs de vos patients (un programme proposé au patient est en lecture seule).</div>
                    </div>
                    <div class="alert alert-warning py-2 small d-none" role="status" id="ajoutRefus"></div>
                    <div class="alert py-2 small d-none alerte-conflit" role="status" id="ajoutConflit"></div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label for="ajoutDate" class="form-label">Date <span class="text-danger" aria-hidden="true">*</span></label>
                            <input type="date" class="form-control" id="ajoutDate" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="ajoutType" class="form-label">Repas <span class="text-danger" aria-hidden="true">*</span></label>
                            <select class="form-select" id="ajoutType" required>
                                <?php foreach (RepasProgramme::TYPES as $code => $libelle): ?>
                                    <option value="<?= e($code) ?>" <?= $code === 'dejeuner' ? 'selected' : '' ?>><?= e($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label for="ajoutPortionsProgramme" class="form-label">Portions pour le patient</label>
                            <select class="form-select" id="ajoutPortionsProgramme">
                                <?php foreach ($choixPortions as $p): ?>
                                    <option value="<?= e((string) $p) ?>" <?= $p === 1.0 ? 'selected' : '' ?>><?= e(Format::nombre($p, floor($p) === $p ? 0 : 1)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <?php if ($programmes !== []): ?>
                    <button type="submit" class="btn btn-primary" id="ajoutValider">
                        <span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
                        <span class="libelle-bouton">Ajouter</span>
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="zoneToasts" aria-live="polite" aria-atomic="false"></div>

<?php require RACINE . '/app/Views/partials/modal_allergie.php'; ?>
