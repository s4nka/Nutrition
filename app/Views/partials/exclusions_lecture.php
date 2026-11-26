<?php
/**
 * Allergies et exclusions d'un patient en LECTURE SEULE (phase 8D), regroupées par niveau :
 * étiquettes colorées (allergie rouge, intolérance orange, aversion grise).
 *
 * Variables :
 * - $exclusions      : PatientExclusion[] ;
 * - $avecDeclarant   : affiche « déclarée par le patient » / « par Dr … » (dossier de l'équipe) ;
 * - $autresPrecisions : texte libre (patient.allergies), facultatif.
 * RG28 : la page qui inclut ce fragment a déjà vérifié l'accès au dossier du patient.
 */
use App\Models\PatientExclusion;

$avecDeclarant = $avecDeclarant ?? false;
$autresPrecisions = $autresPrecisions ?? null;
?>
<?php foreach (PatientExclusion::regrouperParNiveau($exclusions) as $niveauExclusion => $listeExclusions): ?>
    <div class="groupe-exclusions">
        <span class="groupe-exclusions-titre"><?= e(PatientExclusion::NIVEAUX[$niveauExclusion]) ?><?= count($listeExclusions) > 1 ? 's' : '' ?> :</span>
        <ul class="list-unstyled d-inline-flex flex-wrap gap-1 mb-0 align-middle">
            <?php foreach ($listeExclusions as $exclusionLue): ?>
                <li class="etiquette etiquette-lecture etiquette-<?= e($niveauExclusion) ?>">
                    <span class="etiquette-corps">
                        <i class="bi <?= $exclusionLue->estFamille() ? 'bi-collection-fill' : 'bi-basket2-fill' ?> etiquette-icone"
                           title="<?= $exclusionLue->estFamille() ? 'Famille d\'aliments' : 'Aliment' ?>" aria-hidden="true"></i>
                        <span class="etiquette-nom"><?= e($exclusionLue->getNom()) ?></span>
                        <span class="visually-hidden">(<?= $exclusionLue->estFamille() ? 'famille' : 'aliment' ?>)</span>
                        <?php if ($exclusionLue->getPrecision() !== null): ?>
                            <span class="etiquette-precision">— <?= e($exclusionLue->getPrecision()) ?></span>
                        <?php endif; ?>
                        <?php if ($avecDeclarant): ?>
                            <span class="etiquette-declarant">(<?= e($exclusionLue->getTexteDeclaration()) ?>)</span>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endforeach; ?>
<?php if ($autresPrecisions !== null): ?>
    <div class="groupe-exclusions">
        <span class="groupe-exclusions-titre">Autres précisions :</span>
        <span class="texte-multiligne"><?= e($autresPrecisions) ?></span>
    </div>
<?php endif; ?>
