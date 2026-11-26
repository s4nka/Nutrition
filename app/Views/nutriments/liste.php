<?php
/**
 * Paramètres : liste des nutriments suivis (chef).
 * Variables : $nutriments.
 */
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Paramètres'], ['Nutriments suivis', null]];
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0">Nutriments suivis</h1>
    <a href="<?= e(url('nutriments/creer')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter un nutriment
    </a>
</div>
<p class="text-body-secondary">
    Les nutriments <strong>principaux</strong> apparaissent partout (listes, programmes, espace patient) ;
    les <strong>secondaires</strong> seulement dans les fiches détaillées. Le code est fixé à la création.
</p>

<?php if ($nutriments === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'feuille'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Aucun nutriment pour l'instant</h2>
        <p class="text-body-secondary">Ajoutez les nutriments que l'application doit suivre.</p>
        <a href="<?= e(url('nutriments/creer')) ?>" class="btn btn-primary">Ajouter un nutriment</a>
    </div>
<?php else: ?>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col" class="text-end">Ordre</th>
                    <th scope="col">Nom</th>
                    <th scope="col">Code</th>
                    <th scope="col">Unité</th>
                    <th scope="col">Affichage</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($nutriments as $n): ?>
                    <tr>
                        <td class="text-end text-body-secondary"><?= e((string) $n->getOrdre()) ?></td>
                        <td class="fw-semibold"><?= e($n->getNom()) ?></td>
                        <td><code><?= e($n->getCode()) ?></code></td>
                        <td><?= e($n->getUnite()) ?></td>
                        <td>
                            <?php if ($n->estPrincipal()): ?>
                                <span class="badge badge-etat badge-actif">Principal</span>
                            <?php else: ?>
                                <span class="badge badge-etat badge-inactif">Secondaire</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= e(url('nutriments/modifier', ['id' => $n->getId()])) ?>" class="btn btn-sm btn-outline-primary" title="Modifier">
                                <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifier <?= e($n->getNom()) ?></span>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
