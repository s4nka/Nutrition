<?php
/**
 * Fiche d'une famille d'allergènes (chef, phase 8D) : informations, ajout d'un aliment,
 * « Proposer des aliments par mot-clé » (aperçu avant ajout) et liste paginée des aliments.
 * Variables : $famille (Allergene), $aliments, $recherche, $total, $pagination.
 */
use App\Core\Csrf;

$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Paramètres'],
    ['Allergènes', 'allergenes/liste'],
    [$famille->getNom(), null],
];
$scripts = ['js/allergene-famille.js'];
$idFamille = $famille->getId();
?>
<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
    <div>
        <h1 class="titre-page mb-1"><?= e($famille->getNom()) ?></h1>
        <span class="badge <?= $famille->estMajeur() ? 'badge-allergene-majeur' : 'badge-allergene-famille' ?>"><?= e($famille->getBadge()) ?></span>
        <span class="small text-body-secondary ms-2">
            <?= e((string) $famille->getNbAliments()) ?> aliment<?= $famille->getNbAliments() > 1 ? 's' : '' ?> ·
            déclarée par <?= e((string) $famille->getNbPatients()) ?> patient<?= $famille->getNbPatients() > 1 ? 's' : '' ?>
        </span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('allergenes/modifier', ['id' => $idFamille])) ?>" class="btn btn-outline-primary">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i> Renommer / synonymes
        </a>
        <?php if ($famille->getNbPatients() === 0): ?>
            <form method="post" action="<?= e(url('allergenes/supprimer', ['id' => $idFamille])) ?>"
                  data-confirmation="Êtes-vous sûr de vouloir supprimer la famille « <?= e($famille->getNom()) ?> » ? Ses liens avec les aliments seront supprimés (les aliments eux-mêmes sont conservés)."
                  data-confirmation-bouton="Supprimer" data-confirmation-style="danger">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i> Supprimer</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<p class="text-body-secondary mb-4">
    <strong>Synonymes :</strong> <?= e($famille->getSynonymes() ?? 'aucun') ?>
</p>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-plus-circle text-primary me-1" aria-hidden="true"></i> Ajouter un aliment</h2>
            <form method="post" action="<?= e(url('allergenes/ajouter-aliment', ['id' => $idFamille])) ?>" id="formulaireAjoutAliment" novalidate>
                <?= Csrf::champ() ?>
                <input type="hidden" name="aliment_id" id="alimentChoisi" value="">
                <label for="rechercheAliment" class="form-label">Aliment</label>
                <div class="position-relative">
                    <input type="text" class="form-control" id="rechercheAliment" autocomplete="off" maxlength="100"
                           role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="suggestionsAliment"
                           data-url="<?= e(url('aliments/recherche-json')) ?>" placeholder="Tapez au moins 2 lettres">
                    <ul class="list-group position-absolute w-100 shadow-sm liste-suggestions-famille" id="suggestionsAliment" role="listbox" hidden></ul>
                </div>
                <div class="form-text">Choisissez l'aliment dans la liste, puis cliquez sur « Ajouter ».</div>
                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" class="btn btn-primary" id="boutonAjoutAliment" disabled>
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter
                    </button>
                </div>
            </form>
        </section>
    </div>
    <div class="col-lg-7">
        <section class="carte h-100">
            <h2 class="h5 mb-1"><i class="bi bi-magic text-primary me-1" aria-hidden="true"></i> Proposer des aliments par mot-clé</h2>
            <p class="small text-body-secondary">Les aliments dont le nom contient un des mots (séparés par des virgules) et qui ne sont pas encore
                dans la famille sont affichés. Rien n'est ajouté avant que vous ne cochiez et confirmiez.</p>
            <div class="row g-2 align-items-end">
                <div class="col">
                    <label for="motsCles" class="form-label">Mots-clés</label>
                    <input type="text" class="form-control" id="motsCles" maxlength="200" placeholder="Ex. : coco, coprah"
                           data-url="<?= e(url('allergenes/apercu-mot-cle-json', ['id' => $idFamille])) ?>">
                </div>
                <div class="col-auto">
                    <button type="button" class="btn btn-outline-primary" id="boutonApercu"><i class="bi bi-eye me-1" aria-hidden="true"></i> Voir les aliments</button>
                </div>
            </div>
            <form method="post" action="<?= e(url('allergenes/ajouter-aliments', ['id' => $idFamille])) ?>" id="formulaireApercu" class="mt-3" hidden>
                <?= Csrf::champ() ?>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="small fw-semibold" id="resumeApercu" aria-live="polite"></span>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="toutCocher" checked>
                        <label class="form-check-label small" for="toutCocher">Tout cocher</label>
                    </div>
                </div>
                <div class="liste-apercu border rounded p-2" id="listeApercu"></div>
                <div class="d-flex justify-content-end mt-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-all me-1" aria-hidden="true"></i> Ajouter les aliments cochés</button>
                </div>
            </form>
            <p class="small text-body-secondary mt-2 mb-0" id="apercuVide" hidden></p>
        </section>
    </div>
</div>

<section>
    <h2 class="h5 mb-3">Aliments de la famille</h2>
    <form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
        <input type="hidden" name="route" value="allergenes/voir">
        <input type="hidden" name="id" value="<?= e((string) $idFamille) ?>">
        <div class="row g-2 align-items-end">
            <div class="col-sm-8 col-md-6">
                <label for="q" class="form-label">Rechercher dans la famille</label>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>" placeholder="Nom d'aliment">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search me-1" aria-hidden="true"></i> Rechercher</button>
            </div>
        </div>
    </form>

    <?php if ($aliments === []): ?>
        <div class="carte etat-vide">
            <?php $illustration = 'panier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
            <h3 class="h5"><?= $recherche === '' ? 'Aucun aliment dans cette famille pour l\'instant' : 'Aucun aliment ne correspond à « ' . e($recherche) . ' »' ?></h3>
            <p class="text-body-secondary mb-0">Ajoutez un aliment ou utilisez « Proposer des aliments par mot-clé » ci-dessus.</p>
        </div>
    <?php else: ?>
        <div class="carte p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th scope="col">Aliment</th>
                        <th scope="col" class="d-none d-md-table-cell">Catégorie</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($aliments as $a): ?>
                        <tr>
                            <td><a href="<?= e(url('aliments/voir', ['id' => $a['id']])) ?>" class="text-decoration-none"><?= e($a['nom']) ?></a></td>
                            <td class="d-none d-md-table-cell small text-body-secondary"><?= e($a['categorie']) ?></td>
                            <td class="text-end">
                                <form method="post" action="<?= e(url('allergenes/retirer-aliment', ['id' => $idFamille])) ?>" class="d-inline"
                                      data-confirmation="Retirer « <?= e($a['nom']) ?> » de la famille « <?= e($famille->getNom()) ?> » ? Il ne sera plus signalé aux patients qui ont déclaré cette famille."
                                      data-confirmation-bouton="Retirer" data-confirmation-style="danger">
                                    <?= Csrf::champ() ?>
                                    <input type="hidden" name="aliment_id" value="<?= e((string) $a['id']) ?>">
                                    <input type="hidden" name="q" value="<?= e($recherche) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer de la famille">
                                        <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Retirer <?= e($a['nom']) ?></span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <p class="small text-body-secondary mt-2"><?= e((string) $total) ?> aliment<?= $total > 1 ? 's' : '' ?><?= $recherche !== '' ? ' trouvé' . ($total > 1 ? 's' : '') : '' ?>.</p>
        <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
    <?php endif; ?>
</section>
