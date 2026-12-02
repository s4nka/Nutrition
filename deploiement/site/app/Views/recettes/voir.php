<?php
/**
 * Fiche recette : en-tête, ingrédients et contribution de chacun, apports de la
 * recette entière et par portion, avertissement « Estimation incomplète », étapes.
 * Variables : $recette, $contributions, $total, $parPortion, $principaux, $secondaires,
 * $peutModifier, $nbUtilisations,
 * phase 8D : $patientContexte (Patient|null : fiche ouverte depuis son programme), $conflits (ConflitExclusion[]).
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\ConflitExclusion;
use App\Models\PatientExclusion;
use App\Models\Recette;

$r = $recette;
// Phase 8D : niveau le plus grave pour chaque ingrédient exclu par le patient (mise en évidence).
$niveauxParAliment = [];
foreach ($conflits as $c) {
    $niveauxParAliment[$c->getAlimentId()][] = $c;
}
$niveauxParAliment = array_map(fn (array $liste) => ConflitExclusion::niveauLePlusGrave($liste), $niveauxParAliment);
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Recettes', 'recettes/liste'], [$r->getNom(), null]];
$colonnes = [['energie', 'Énergie', 'kcal'], ['proteines', 'Protéines', 'g'], ['glucides', 'Glucides', 'g'], ['lipides', 'Lipides', 'g']];

// Nutriments principaux dont l'estimation est incomplète, et ingrédients concernés
$nomsNutriments = [];
foreach ($principaux as $n) {
    $nomsNutriments[$n->getCode()] = $n->getNom();
}
$incomplets = $total->getIncompletsParNutriment(array_keys($nomsNutriments));
$nomsSecondaires = [];
foreach ($secondaires as $n) {
    $nomsSecondaires[$n->getCode()] = $n->getNom();
}
$secondairesIncomplets = $total->getIncompletsParNutriment(array_keys($nomsSecondaires));

/** Une ligne du tableau des apports (recette entière / par portion). */
$ligneApport = function ($n) use ($total, $parPortion): void {
    $code = $n->getCode(); ?>
    <tr class="<?= str_starts_with($n->getNom(), 'dont') ? 'ligne-detail' : '' ?>">
        <th scope="row" class="fw-normal">
            <?= e($n->getNom()) ?>
            <?php if (!$total->estComplet($code)): ?><span class="marque-incomplet" title="Estimation incomplète">*</span><?php endif; ?>
        </th>
        <td class="text-end"><?= Format::valeurHtml($total->get($code), $n->getUnite()) ?></td>
        <td class="text-end fw-semibold"><?= Format::valeurHtml($parPortion->get($code), $n->getUnite()) ?></td>
    </tr>
<?php };
?>
<!-- En-tête visible seulement sur la version imprimée (feuille de style d'impression, app.css §14) -->
<div class="entete-impression">
    <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="28" height="28">
    <span><?= e(APP_NAME) ?> — Fiche recette</span>
    <span class="ms-auto small fw-normal">Imprimée le <?= e(Format::date(new DateTimeImmutable('today'))) ?></span>
</div>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
    <div>
        <h1 class="titre-page mb-2"><?= e($r->getNom()) ?></h1>
        <div class="d-flex flex-wrap gap-2 align-items-center small text-body-secondary">
            <span class="badge badge-categorie"><?= e($r->getCategorieNom()) ?></span>
            <span><?= e(Recette::ORIGINES[$r->getOrigine()]) ?></span>
            <span>· <i class="bi bi-people me-1" aria-hidden="true"></i><?= e((string) $r->getNbPortions()) ?> portion<?= $r->getNbPortions() > 1 ? 's' : '' ?></span>
            <?php if ($r->getTempsPreparation() !== null): ?>
                <span>· <i class="bi bi-clock me-1" aria-hidden="true"></i><?= e((string) $r->getTempsPreparation()) ?> min</span>
            <?php endif; ?>
            <span>· Par <?= e($r->getAuteurNom()) ?></span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
        <button type="button" class="btn btn-outline-secondary" data-imprimer>
            <i class="bi bi-printer me-1" aria-hidden="true"></i> Imprimer
        </button>
        <?php if ($peutModifier): ?>
            <a href="<?= e(url('recettes/modifier', ['id' => $r->getId()])) ?>" class="btn btn-outline-primary">
                <i class="bi bi-pencil me-1" aria-hidden="true"></i> Modifier
            </a>
        <?php endif; ?>
        <form method="post" action="<?= e(url('recettes/dupliquer', ['id' => $r->getId()])) ?>" class="m-0"
              data-confirmation="Créer une copie de « <?= e($r->getNom()) ?> » ? Vous pourrez ensuite modifier la copie."
              data-confirmation-bouton="Dupliquer">
            <?= Csrf::champ() ?>
            <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-copy me-1" aria-hidden="true"></i> Dupliquer</button>
        </form>
        <?php if ($peutModifier): ?>
            <form method="post" action="<?= e(url('recettes/supprimer', ['id' => $r->getId()])) ?>" class="m-0"
                  data-confirmation="Êtes-vous sûr de vouloir supprimer la recette « <?= e($r->getNom()) ?> » ? Cette action est définitive."
                  data-confirmation-bouton="Supprimer la recette" data-confirmation-style="danger">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i> Supprimer</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($r->getDescription() !== null): ?>
    <p class="lead-recette texte-multiligne"><?= e($r->getDescription()) ?></p>
<?php endif; ?>

<?php if ($patientContexte !== null): ?>
    <?php // Phase 8D (RG27) : fiche ouverte depuis le programme d'un patient. ?>
    <?php $niveauConflit = ConflitExclusion::niveauLePlusGrave($conflits); ?>
    <?php if ($conflits === []): ?>
        <div class="alert alert-success d-flex gap-2" role="status">
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            <div>Aucune des allergies ou exclusions déclarées de <?= e($patientContexte->getNomComplet()) ?> dans cette recette.</div>
        </div>
    <?php else: ?>
        <div class="alert <?= $niveauConflit === 'allergie' ? 'alert-danger' : 'alert-warning' ?> alerte-conflit alerte-conflit-<?= e($niveauConflit) ?>" role="alert">
            <strong><i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
                Attention pour <?= e($patientContexte->getNomComplet()) ?> :</strong>
            <ul class="mb-0 mt-1">
                <?php foreach (array_unique(array_map(fn ($c) => $c->getTexte(), $conflits)) as $texteConflit): ?>
                    <li><?= e($texteConflit) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($incomplets !== []): ?>
    <div class="alert alert-warning" role="status">
        <strong><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i> Estimation incomplète.</strong>
        Certaines valeurs sont inconnues dans la table de composition ; elles comptent pour 0 :
        <ul class="mb-0 mt-1">
            <?php foreach ($incomplets as $code => $ingredients): ?>
                <li><?= e($nomsNutriments[$code]) ?> : <?= e(implode(', ', $ingredients)) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-7">
        <section class="carte mb-4">
            <h2 class="h5 mb-1">Ingrédients</h2>
            <p class="small text-body-secondary mb-3">Quantités en poids cru (partie comestible), pour la recette entière.</p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                    <tr>
                        <th scope="col">Aliment</th>
                        <th scope="col" class="text-end">Quantité</th>
                        <?php foreach ($colonnes as [, $libelle]): ?>
                            <th scope="col" class="text-end"><?= e($libelle) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($contributions as ['ingredient' => $ingredient, 'apports' => $apports]): ?>
                        <?php $aliment = $ingredient->getAliment(); ?>
                        <?php $niveauAliment = $niveauxParAliment[$aliment->getId()] ?? null; ?>
                        <tr class="<?= $niveauAliment !== null ? 'repas-conflit repas-conflit-' . e($niveauAliment) : '' ?>">
                            <td>
                                <a href="<?= e(url('aliments/voir', ['id' => $aliment->getId()])) ?>"><?= e($aliment->getNom()) ?></a>
                                <?php if ($niveauAliment !== null): ?>
                                    <span class="badge badge-conflit badge-conflit-<?= e($niveauAliment) ?> ms-1"><?= e(PatientExclusion::NIVEAUX[$niveauAliment]) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap"><?= e(Format::quantite($ingredient->getQuantite(), $aliment->getUnite())) ?></td>
                            <?php foreach ($colonnes as [$code, , $unite]): ?>
                                <td class="text-end text-nowrap"><?= Format::valeurHtml($apports->get($code), $unite) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                    <tr class="fw-semibold">
                        <th scope="row" colspan="2">Total de la recette</th>
                        <?php foreach ($colonnes as [$code, , $unite]): ?>
                            <td class="text-end text-nowrap"><?= Format::valeurHtml($total->get($code), $unite) ?></td>
                        <?php endforeach; ?>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <section class="carte">
            <h2 class="h5 mb-3">Préparation</h2>
            <?php $etapes = $r->getEtapes(); ?>
            <?php if ($etapes === []): ?>
                <p class="text-body-secondary mb-0">Aucune étape de préparation n'a été saisie.</p>
            <?php else: ?>
                <ol class="etapes mb-0">
                    <?php foreach ($etapes as $etape): ?>
                        <li><?= e($etape) ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>

    <div class="col-xl-5">
        <section class="carte">
            <h2 class="h5 mb-3">Apports nutritionnels</h2>
            <table class="table table-sm align-middle tableau-valeurs mb-2">
                <caption class="visually-hidden">Apports de la recette entière et d'une portion</caption>
                <thead>
                <tr>
                    <th scope="col">Nutriment</th>
                    <th scope="col" class="text-end">Recette entière</th>
                    <th scope="col" class="text-end">Par portion</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($principaux as $n) {
                    $ligneApport($n);
                } ?>
                </tbody>
            </table>
            <?php if ($secondaires !== []): ?>
                <button class="btn btn-link btn-sm px-0" type="button" data-bs-toggle="collapse" data-bs-target="#nutrimentsSecondaires"
                        aria-expanded="false" aria-controls="nutrimentsSecondaires">
                    <i class="bi bi-chevron-down me-1" aria-hidden="true"></i> Minéraux et vitamines
                </button>
                <div class="collapse" id="nutrimentsSecondaires">
                    <table class="table table-sm align-middle tableau-valeurs mb-2">
                        <caption class="visually-hidden">Minéraux et vitamines</caption>
                        <tbody>
                        <?php foreach ($secondaires as $n) {
                            $ligneApport($n);
                        } ?>
                        </tbody>
                    </table>
                    <?php if ($secondairesIncomplets !== []): ?>
                        <p class="small text-body-secondary mb-0">
                            <span class="marque-incomplet">*</span> Valeurs inconnues pour :
                            <?php foreach ($secondairesIncomplets as $code => $ingredients): ?>
                                <?= e($nomsSecondaires[$code]) ?> (<?= e(implode(', ', $ingredients)) ?>) ;
                            <?php endforeach; ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <p class="small text-body-secondary mt-3 mb-0">
                Une portion = 1/<?= e((string) $r->getNbPortions()) ?> de la recette. Valeurs arrondies à l'affichage seulement.
                <?php if ($nbUtilisations > 0): ?>
                    <br class="no-print"><span class="no-print"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Planifiée dans <?= e((string) $nbUtilisations) ?> repas de programmes alimentaires.</span>
                <?php endif; ?>
            </p>
        </section>
    </div>
</div>
