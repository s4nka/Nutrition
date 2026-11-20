<?php
/**
 * Tableau de bord de l'équipe.
 * Variables : $utilisateurConnecte, $indicateurs (chef : ['actifs' => int, 'inactifs' => int] ; sinon null).
 */
use App\Core\Format;

$aujourdhui = new DateTimeImmutable('today');
?>
<section class="bandeau-accueil mb-4">
    <div>
        <p class="mb-1 text-uppercase small fw-semibold opacity-75"><?= e(Format::majuscule(Format::dateLongue($aujourdhui))) ?></p>
        <h1 class="h3 mb-2">Bonjour, <?= e($utilisateurConnecte->getPrenom()) ?> !</h1>
        <p class="mb-0 opacity-75">Bienvenue dans votre espace <?= e(APP_NAME) ?>.</p>
    </div>
    <i class="bi bi-flower1 bandeau-icone d-none d-md-block" aria-hidden="true"></i>
</section>

<?php if ($indicateurs !== null): ?>
    <h2 class="h5 mb-3">L'équipe de la clinique</h2>
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <a class="carte carte-indicateur" href="<?= e(url('nutritionnistes/liste', ['etat' => 'actif'])) ?>">
                <span class="indicateur-icone"><i class="bi bi-person-check" aria-hidden="true"></i></span>
                <span>
                    <span class="indicateur-valeur"><?= e((string) $indicateurs['actifs']) ?></span>
                    <span class="indicateur-libelle">Nutritionniste<?= $indicateurs['actifs'] > 1 ? 's' : '' ?> actif<?= $indicateurs['actifs'] > 1 ? 's' : '' ?></span>
                </span>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a class="carte carte-indicateur" href="<?= e(url('nutritionnistes/liste', ['etat' => 'inactif'])) ?>">
                <span class="indicateur-icone indicateur-icone-neutre"><i class="bi bi-person-dash" aria-hidden="true"></i></span>
                <span>
                    <span class="indicateur-valeur"><?= e((string) $indicateurs['inactifs']) ?></span>
                    <span class="indicateur-libelle">Compte<?= $indicateurs['inactifs'] > 1 ? 's' : '' ?> désactivé<?= $indicateurs['inactifs'] > 1 ? 's' : '' ?></span>
                </span>
            </a>
        </div>
    </div>
<?php endif; ?>

<h2 class="h5 mb-3">Raccourcis</h2>
<div class="row g-3">
    <?php if ($indicateurs !== null): ?>
        <div class="col-md-6 col-xl-4">
            <a class="carte carte-raccourci" href="<?= e(url('nutritionnistes/creer')) ?>">
                <i class="bi bi-person-plus" aria-hidden="true"></i>
                <span><strong>Ajouter un nutritionniste</strong><br><span class="small text-body-secondary">Créer le compte d'un membre de l'équipe</span></span>
            </a>
        </div>
    <?php endif; ?>
    <div class="col-md-6 col-xl-4">
        <a class="carte carte-raccourci" href="<?= e(url('compte/index')) ?>">
            <i class="bi bi-person-gear" aria-hidden="true"></i>
            <span><strong>Mon compte</strong><br><span class="small text-body-secondary">Mes informations et mon mot de passe</span></span>
        </a>
    </div>
</div>
