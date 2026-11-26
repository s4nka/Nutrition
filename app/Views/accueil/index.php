<?php
/**
 * Page d'accueil publique de la clinique (phase 8B).
 * Sections : présentation (hero), nos services, comment ça marche, notre équipe, horaires et contact.
 * Variables : $equipe (Nutritionniste[] : comptes ACTIFS, chef compris).
 * Confidentialité : pour l'équipe, seuls le nom, le titre et la spécialité sont affichés
 * (jamais l'e-mail ni le téléphone personnels) ; le contact passe par la clinique.
 */

use App\Core\Format;

$services = [
    ['person-heart', 'Consultation et suivi', 'Un nutritionniste vous reçoit, fait le point sur vos habitudes, votre santé et vos objectifs, puis vous accompagne dans la durée.'],
    ['calendar2-week', 'Programmes personnalisés', 'Des menus datés, jour par jour, à base de plats algériens et modernes : couscous, chorba, tajines… avec leurs apports calculés.'],
    ['phone', 'Suivi en ligne de vos repas', 'Depuis votre téléphone, consultez vos repas du jour et indiquez ceux que vous avez réalisés. Votre nutritionniste suit vos progrès.'],
    ['book', 'Bibliothèque de recettes', 'Plus de trente recettes avec leurs ingrédients, leurs quantités par portion et leurs étapes de préparation.'],
];
$etapes = [
    ['pencil-square', 'Vous vous inscrivez', 'En quelques minutes, en ligne. Vous pouvez indiquer le nutritionniste que vous souhaitez et le motif de votre consultation.'],
    ['person-check', 'Un nutritionniste vous est attribué', 'Le responsable de la clinique étudie votre demande et vous confie à un membre de l\'équipe, qui vous contacte.'],
    ['clipboard2-check', 'Vous recevez et suivez votre programme', 'Après la première consultation, votre programme apparaît dans votre espace. Vous indiquez vos repas au fil des jours.'],
];
?>
<section class="hero-public">
    <!-- Fond animé : trois taches de couleur floues qui dérivent lentement (CSS, transform seulement). -->
    <div class="hero-fond" aria-hidden="true">
        <span class="tache tache-1"></span>
        <span class="tache tache-2"></span>
        <span class="tache tache-3"></span>
    </div>
    <div class="container position-relative">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <p class="sur-titre mb-2 entree" style="--i: 0"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Clinique de nutrition à Alger</p>
                <h1 class="hero-titre">
                    <span class="ligne-titre" style="--i: 1"><?= e(APP_NAME) ?> :</span>
                    <span class="ligne-titre" style="--i: 2">votre alimentation,</span>
                    <span class="ligne-titre ligne-titre-accent" style="--i: 3">plat par plat</span>
                </h1>
                <p class="hero-texte entree" style="--i: 4">
                    Notre équipe de nutritionnistes vous accompagne avec des programmes alimentaires construits
                    à partir des plats que vous aimez. Nous vous promettons un suivi personnalisé, réaliste et
                    fidèle à la cuisine algérienne.
                </p>
                <div class="d-flex flex-wrap gap-2 entree" style="--i: 5">
                    <a href="<?= e(url('inscription/formulaire')) ?>" class="btn btn-accent btn-lg btn-lueur">
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> S'inscrire en ligne
                    </a>
                    <a href="#fonctionnement" class="btn btn-outline-primary btn-lg">Comment ça marche ?</a>
                </div>
                <p class="small text-body-secondary mt-3 mb-0 entree" style="--i: 6">
                    Déjà suivi(e) ? <a href="<?= e(url('auth/connexion')) ?>">Connectez-vous à votre espace</a>.
                </p>
            </div>
            <div class="col-lg-6" aria-hidden="true">
                <!-- Illustration originale en SVG (aucune photo) : une assiette de couscous. -->
                <div class="illustration-assiette entree-zoom">
                    <?php require RACINE . '/app/Views/partials/illustrations/assiette_couscous.php'; ?>
                    <span class="forme-pastille forme-pastille-1"><i class="bi bi-heart-pulse"></i> Suivi</span>
                    <span class="forme-pastille forme-pastille-2"><i class="bi bi-calendar-check"></i> Programme</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Phase 8E : la clinique en chiffres (vrais nombres lus en base, animés à l'apparition). -->
<section class="section-chiffres" aria-labelledby="titreChiffres">
    <div class="container">
        <h2 class="visually-hidden" id="titreChiffres">La clinique en chiffres</h2>
        <ul class="row g-3 list-unstyled mb-0" data-reveler>
            <?php foreach ([
                ['journal-text', $chiffres['recettes'], $chiffres['recettes'] > 1 ? 'recettes, surtout des plats algériens' : 'recette'],
                ['basket', $chiffres['aliments'], $chiffres['aliments'] > 1 ? 'aliments dans notre base nutritionnelle' : 'aliment dans notre base'],
                ['people', $chiffres['nutritionnistes'], $chiffres['nutritionnistes'] > 1 ? 'nutritionnistes à votre écoute' : 'nutritionniste à votre écoute'],
            ] as $rang => [$icone, $nombre, $libelle]): ?>
                <li class="col-md-4" style="--i: <?= e((string) $rang) ?>">
                    <div class="carte carte-chiffre">
                        <span class="pastille-icone" aria-hidden="true"><i class="bi bi-<?= e($icone) ?>"></i></span>
                        <span>
                            <span class="chiffre-valeur" data-compteur><?= e(Format::nombre((float) $nombre, 0)) ?></span>
                            <span class="chiffre-libelle"><?= e($libelle) ?></span>
                        </span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<section class="section-publique" id="services" aria-labelledby="titreServices">
    <div class="container">
        <h2 class="titre-section" id="titreServices" data-reveler>Nos services</h2>
        <p class="intro-section" data-reveler>Tout ce qu'il faut pour manger mieux, sans renoncer aux plats de chez nous.</p>
        <div class="row g-3" data-reveler>
            <?php foreach ($services as $rang => [$icone, $titreService, $texte]): ?>
                <div class="col-sm-6 col-lg-3" style="--i: <?= e((string) $rang) ?>">
                    <article class="carte carte-service h-100" data-inclinable>
                        <span class="pastille-icone" aria-hidden="true"><i class="bi bi-<?= e($icone) ?>"></i></span>
                        <h3 class="h5 mt-3"><?= e($titreService) ?></h3>
                        <p class="mb-0 text-body-secondary"><?= e($texte) ?></p>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section-publique section-teintee" id="fonctionnement" aria-labelledby="titreFonctionnement">
    <div class="container">
        <h2 class="titre-section" id="titreFonctionnement" data-reveler>Comment ça marche</h2>
        <p class="intro-section" data-reveler>Trois étapes, et vous voilà accompagné(e).</p>
        <ol class="row g-3 etapes-publiques list-unstyled mb-0" data-reveler>
            <?php foreach ($etapes as $numero => [$icone, $titreEtape, $texte]): ?>
                <li class="col-md-4" style="--i: <?= e((string) $numero) ?>">
                    <div class="carte h-100 carte-etape">
                        <span class="numero-etape" aria-hidden="true"><?= e((string) ($numero + 1)) ?></span>
                        <h3 class="h5"><span class="visually-hidden">Étape <?= e((string) ($numero + 1)) ?> : </span>
                            <i class="bi bi-<?= e($icone) ?> text-primary me-1" aria-hidden="true"></i><?= e($titreEtape) ?></h3>
                        <p class="mb-0 text-body-secondary"><?= e($texte) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        <div class="text-center mt-4">
            <a href="<?= e(url('inscription/formulaire')) ?>" class="btn btn-primary btn-lg">Commencer mon inscription</a>
        </div>
    </div>
</section>

<section class="section-publique" id="equipe" aria-labelledby="titreEquipe">
    <div class="container">
        <h2 class="titre-section" id="titreEquipe" data-reveler>Notre équipe</h2>
        <p class="intro-section" data-reveler>Des nutritionnistes diplômés, à votre écoute.</p>
        <?php if ($equipe === []): ?>
            <p class="text-body-secondary">La présentation de l'équipe sera bientôt disponible.</p>
        <?php else: ?>
            <div class="row g-3" data-reveler>
                <?php foreach ($equipe as $rang => $membre): ?>
                    <div class="col-sm-6 col-lg-4" style="--i: <?= e((string) $rang) ?>">
                        <article class="carte carte-membre h-100">
                            <span class="avatar avatar-grand" aria-hidden="true"><?= e($membre->getInitiales()) ?></span>
                            <div>
                                <h3 class="h5 mb-1"><?= e($membre->getNomComplet()) ?></h3>
                                <p class="mb-1 fw-semibold text-primary small"><?= e($membre->getLibelleRole()) ?></p>
                                <p class="mb-0 text-body-secondary small"><?= e($membre->getSpecialite() ?? 'Nutrition générale') ?></p>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section-publique section-teintee" id="contact" aria-labelledby="titreContact">
    <div class="container">
        <h2 class="titre-section" id="titreContact" data-reveler>Horaires et contact</h2>
        <div class="row g-3" data-reveler>
            <div class="col-md-6">
                <div class="carte h-100">
                    <h3 class="h5"><i class="bi bi-clock text-primary me-1" aria-hidden="true"></i> Horaires d'ouverture</h3>
                    <dl class="liste-infos liste-horaires mb-0">
                        <?php foreach (CLINIQUE_HORAIRES as $jours => $horaire): ?>
                            <dt><?= e($jours) ?></dt>
                            <dd><?= e($horaire) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
            <div class="col-md-6">
                <div class="carte h-100">
                    <h3 class="h5"><i class="bi bi-geo-alt text-primary me-1" aria-hidden="true"></i> Nous contacter</h3>
                    <dl class="liste-infos mb-0">
                        <dt>Adresse</dt>
                        <dd><?= e(CLINIQUE_ADRESSE) ?></dd>
                        <dt>Téléphone</dt>
                        <dd><?= e(CLINIQUE_TELEPHONE) ?></dd>
                        <dt>E-mail</dt>
                        <dd><?= e(CLINIQUE_EMAIL) ?></dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</section>
