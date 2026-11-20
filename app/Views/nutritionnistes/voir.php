<?php
/**
 * Fiche d'un nutritionniste (chef).
 * Variables : $nutritionniste.
 */
use App\Core\Csrf;
use App\Core\Format;

$n = $nutritionniste;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Nutritionnistes', 'nutritionnistes/liste'],
    [$n->getNomComplet(), null],
];
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex align-items-center gap-3">
        <span class="avatar avatar-grand" aria-hidden="true"><?= e($n->getInitiales()) ?></span>
        <div>
            <h1 class="titre-page mb-1"><?= e($n->getNomComplet()) ?></h1>
            <?php if ($n->estActif()): ?>
                <span class="badge badge-etat badge-actif">Compte actif</span>
            <?php else: ?>
                <span class="badge badge-etat badge-inactif">Compte désactivé</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('nutritionnistes/modifier', ['id' => $n->getId()])) ?>" class="btn btn-outline-primary">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i> Modifier
        </a>
        <?php if ($n->estActif()): ?>
            <form method="post" action="<?= e(url('nutritionnistes/desactiver', ['id' => $n->getId()])) ?>" class="m-0"
                  data-confirmation="Êtes-vous sûr de vouloir désactiver le compte de <?= e($n->getNomComplet()) ?> ? Cette personne ne pourra plus se connecter, mais son historique sera conservé."
                  data-confirmation-bouton="Désactiver le compte" data-confirmation-style="danger">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-outline-danger">
                    <i class="bi bi-person-dash me-1" aria-hidden="true"></i> Désactiver
                </button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= e(url('nutritionnistes/activer', ['id' => $n->getId()])) ?>" class="m-0"
                  data-confirmation="Réactiver le compte de <?= e($n->getNomComplet()) ?> ? Cette personne pourra de nouveau se connecter."
                  data-confirmation-bouton="Réactiver le compte">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-person-check me-1" aria-hidden="true"></i> Réactiver
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<section class="carte">
    <h2 class="h5 mb-3">Informations</h2>
    <dl class="liste-infos liste-infos-large">
        <dt>Nom</dt>
        <dd><?= e($n->getNom()) ?></dd>
        <dt>Prénom</dt>
        <dd><?= e($n->getPrenom()) ?></dd>
        <dt>E-mail</dt>
        <dd><a href="mailto:<?= e($n->getEmail()) ?>"><?= e($n->getEmail()) ?></a></dd>
        <dt>Téléphone</dt>
        <dd><?= e($n->getTelephone() ?? Format::INCONNU) ?></dd>
        <dt>Spécialité</dt>
        <dd><?= e($n->getSpecialite() ?? Format::INCONNU) ?></dd>
        <dt>Compte créé le</dt>
        <dd><?= e(Format::dateHeure($n->getDateCreation())) ?></dd>
        <dt>Dernière connexion</dt>
        <dd><?= e($n->getDerniereConnexion() === null ? 'Jamais' : Format::dateHeure($n->getDerniereConnexion())) ?></dd>
    </dl>
</section>
