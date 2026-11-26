<?php
/**
 * Espace patient — fiche d'un repas : plat, portions recommandées, ingrédients avec les
 * quantités AJUSTÉES à la portion du patient, apports de sa portion, étapes, suivi (RG12).
 *
 * Variables : $repas (RepasProgramme), $recette (Recette), $programme (Programme),
 *             $ingredients (Ingredient[] ajustés), $apports (ApportsNutritionnels de sa portion),
 *             $principaux, $secondaires (Nutriment[]), $carte (données de la carte de suivi).
 */
use App\Core\Format;
use App\Models\Programme;

$avecBoutons = true;
$avecLien = false;
$incompletsPrincipaux = $apports->getIncompletsParNutriment(array_map(fn ($n) => $n->getCode(), $principaux));
$etapes = $recette->getEtapes();
$semaineDuRepas = $programme->numeroSemaineDe($repas->getDateRepas());
if (!$programme->estAccepte()) {
    // Phase 8C : repas d'un programme proposé (ou à revoir) → retour à la page d'examen.
    [$retour, $libelleRetour] = [url('patient/programme-propose', ['id' => $programme->getId(), 'semaine' => $semaineDuRepas]), 'Programme proposé'];
} elseif ($programme->getStatut() === Programme::STATUT_TERMINE) {
    [$retour, $libelleRetour] = [url('patient/programme', ['id' => $programme->getId(), 'semaine' => $semaineDuRepas]), 'Mon programme'];
} else {
    [$retour, $libelleRetour] = [url('patient/programme', ['semaine' => $semaineDuRepas]), 'Mon programme'];
}
?>
<a href="<?= e($retour) ?>" class="lien-retour"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?= e($libelleRetour) ?></a>
<p class="text-body-secondary small mb-1">
    <?= e($repas->getLibelleType()) ?> · <?= e(Format::majuscule(Format::dateLongue($repas->getDateRepas()))) ?>
</p>
<h1 class="titre-page mb-1"><?= e($recette->getNom()) ?></h1>
<p class="small text-body-secondary mb-3">
    <?= e($recette->getCategorieNom()) ?>
    <?php if ($recette->getTempsPreparation() !== null): ?>
        · <i class="bi bi-clock me-1" aria-hidden="true"></i>préparation <?= e((string) $recette->getTempsPreparation()) ?> min
    <?php endif; ?>
</p>

<section class="carte mb-3" aria-label="Mon suivi">
    <?php require __DIR__ . '/_repas.php'; ?>
</section>

<section class="carte mb-3" aria-labelledby="titreIngredients">
    <h2 class="h5" id="titreIngredients"><i class="bi bi-basket text-primary me-1" aria-hidden="true"></i> Pour ma portion</h2>
    <p class="small text-body-secondary">
        Portions recommandées : <strong><?= e(Format::portions($repas->getNbPortions())) ?></strong>
        (la recette complète fait <?= e(Format::portions((float) $recette->getNbPortions())) ?>).
        Quantités en poids cru, partie comestible.
    </p>
    <ul class="liste-ingredients-patient">
        <?php foreach ($ingredients as $ingredient): ?>
            <li>
                <span><?= e($ingredient->getAliment()->getNom()) ?></span>
                <strong><?= e(Format::quantite($ingredient->getQuantite(), $ingredient->getAliment()->getUnite())) ?></strong>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<section class="carte mb-3" aria-labelledby="titreApports">
    <h2 class="h5" id="titreApports"><i class="bi bi-clipboard2-pulse text-primary me-1" aria-hidden="true"></i> Ce que m'apporte ce repas</h2>
    <dl class="apports-patient">
        <?php foreach ($principaux as $n): ?>
            <div>
                <dt><?= e($n->getNom()) ?><?= $apports->estComplet($n->getCode()) ? '' : ' *' ?></dt>
                <dd><?= Format::valeurHtml($apports->get($n->getCode()), $n->getUnite()) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php if ($incompletsPrincipaux !== []): ?>
        <p class="small text-body-secondary">* Estimation incomplète : certaines valeurs sont inconnues dans la table de composition.</p>
    <?php endif; ?>
    <?php if ($secondaires !== []): ?>
        <button class="btn btn-link btn-sm px-0" type="button" data-bs-toggle="collapse" data-bs-target="#apportsSecondaires"
                aria-expanded="false" aria-controls="apportsSecondaires">
            <i class="bi bi-chevron-down me-1" aria-hidden="true"></i> Minéraux et vitamines
        </button>
        <div class="collapse" id="apportsSecondaires">
            <dl class="apports-patient apports-patient-secondaires mt-2 mb-0">
                <?php foreach ($secondaires as $n): ?>
                    <div>
                        <dt><?= e($n->getNom()) ?><?= $apports->estComplet($n->getCode()) ? '' : ' *' ?></dt>
                        <dd><?= Format::valeurHtml($apports->get($n->getCode()), $n->getUnite()) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endif; ?>
</section>

<?php if ($etapes !== []): ?>
    <section class="carte mb-3" aria-labelledby="titreEtapes">
        <h2 class="h5" id="titreEtapes"><i class="bi bi-list-ol text-primary me-1" aria-hidden="true"></i> Préparation</h2>
        <p class="small text-body-secondary">Les étapes concernent la recette complète (<?= e(Format::portions((float) $recette->getNbPortions())) ?>).</p>
        <ol class="etapes-patient mb-0">
            <?php foreach ($etapes as $etape): ?>
                <li><?= e($etape) ?></li>
            <?php endforeach; ?>
        </ol>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/_suivi_commun.php'; ?>
