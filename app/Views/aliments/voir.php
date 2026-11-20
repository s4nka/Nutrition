<?php
/**
 * Fiche d'un aliment : valeurs pour 100 g/ml (principales puis secondaires), origine, recettes qui l'utilisent.
 * Variables : $aliment, $principaux, $secondaires, $recettes, $peutModifier.
 */
use App\Core\Csrf;
use App\Core\Format;

$a = $aliment;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Aliments', 'aliments/liste'],
    [$a->getNom(), null],
];
$pour = 'Pour 100 ' . $a->getUnite();
?>
<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
    <div>
        <h1 class="titre-page mb-1"><?= e($a->getNom()) ?></h1>
        <p class="mb-0 text-body-secondary">
            <?= e($a->getCategorieNom()) ?> ·
            <?php if ($a->estCiqual()): ?>
                <span class="badge badge-source-ciqual">Ciqual</span>
            <?php else: ?>
                <span class="badge badge-source-perso">Personnalisé</span>
            <?php endif; ?>
        </p>
    </div>
    <?php if ($peutModifier): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('aliments/modifier', ['id' => $a->getId()])) ?>" class="btn btn-outline-primary">
                <i class="bi bi-pencil me-1" aria-hidden="true"></i> Modifier
            </a>
            <form method="post" action="<?= e(url('aliments/supprimer', ['id' => $a->getId()])) ?>" class="m-0"
                  data-confirmation="Êtes-vous sûr de vouloir supprimer l'aliment « <?= e($a->getNom()) ?> » ? Cette action est définitive."
                  data-confirmation-bouton="Supprimer l'aliment" data-confirmation-style="danger">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-outline-danger">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i> Supprimer
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="carte">
            <h2 class="h5 mb-3">Valeurs nutritionnelles <span class="text-body-secondary fw-normal fs-6">— <?= e(mb_strtolower($pour)) ?></span></h2>
            <table class="table table-sm align-middle mb-3 tableau-valeurs">
                <caption class="visually-hidden">Valeurs nutritionnelles principales, <?= e(mb_strtolower($pour)) ?></caption>
                <thead>
                <tr><th scope="col">Nutriments principaux</th><th scope="col" class="text-end"><?= e($pour) ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($principaux as $n): ?>
                    <tr class="<?= str_starts_with($n->getNom(), 'dont') ? 'ligne-detail' : '' ?>">
                        <th scope="row" class="fw-normal"><?= e($n->getNom()) ?></th>
                        <td class="text-end"><?= Format::valeurHtml($a->getValeur($n->getCode()), $n->getUnite()) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($secondaires !== []): ?>
                <table class="table table-sm align-middle mb-0 tableau-valeurs">
                    <caption class="visually-hidden">Valeurs nutritionnelles secondaires</caption>
                    <thead>
                    <tr><th scope="col">Minéraux et vitamines</th><th scope="col" class="text-end"><?= e($pour) ?></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($secondaires as $n): ?>
                        <tr>
                            <th scope="row" class="fw-normal"><?= e($n->getNom()) ?></th>
                            <td class="text-end"><?= Format::valeurHtml($a->getValeur($n->getCode()), $n->getUnite()) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p class="small text-body-secondary mt-3 mb-0">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                Valeurs pour 100 <?= e($a->getUnite()) ?> de partie comestible crue. « — » : donnée non disponible
                (comptée pour 0 dans les calculs, qui sont alors signalés comme incomplets).
            </p>
        </section>
    </div>

    <div class="col-lg-5">
        <section class="carte mb-4">
            <h2 class="h5 mb-3">Origine</h2>
            <dl class="liste-infos mb-0">
                <dt>Source</dt>
                <dd><?= e($a->estCiqual() ? 'Table Ciqual (ANSES)' : 'Ajout personnalisé') ?></dd>
                <?php if ($a->estCiqual()): ?>
                    <dt>Code Ciqual</dt>
                    <dd><?= e((string) $a->getCodeCiqual()) ?></dd>
                <?php else: ?>
                    <dt>Ajouté par</dt>
                    <dd><?= e($a->getCreateurNom() ?? Format::INCONNU) ?></dd>
                    <dt>Le</dt>
                    <dd><?= e(Format::dateHeure($a->getDateCreation())) ?></dd>
                <?php endif; ?>
                <dt>Unité</dt>
                <dd>Valeurs pour 100 <?= e($a->getUnite()) ?></dd>
                <?php if ($a->getRemarque() !== null): ?>
                    <dt>Remarque</dt>
                    <dd class="texte-multiligne"><?= e($a->getRemarque()) ?></dd>
                <?php endif; ?>
            </dl>
        </section>

        <section class="carte">
            <h2 class="h5 mb-3">Recettes qui l'utilisent</h2>
            <?php if ($recettes === []): ?>
                <p class="text-body-secondary mb-0">Aucune recette n'utilise cet aliment pour l'instant.</p>
            <?php else: ?>
                <ul class="mb-0">
                    <?php foreach ($recettes as $r): ?>
                        <li><a href="<?= e(url('recettes/voir', ['id' => $r['id']])) ?>"><?= e($r['nom']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
                <p class="small text-body-secondary mt-2 mb-0">Un aliment utilisé dans une recette ne peut pas être supprimé.</p>
            <?php endif; ?>
        </section>
    </div>
</div>
