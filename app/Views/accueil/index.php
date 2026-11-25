<?php
/**
 * Page d'accueil publique de la clinique (phase 8B).
 * Sections : présentation (hero), nos services, comment ça marche, notre équipe, horaires et contact.
 * Variables : $equipe (Nutritionniste[] : comptes ACTIFS, chef compris).
 * Confidentialité : pour l'équipe, seuls le nom, le titre et la spécialité sont affichés
 * (jamais l'e-mail ni le téléphone personnels) ; le contact passe par la clinique.
 */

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
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <p class="sur-titre mb-2"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Clinique de nutrition à Alger</p>
                <h1 class="hero-titre"><?= e(APP_NAME) ?> : votre alimentation, plat par plat</h1>
                <p class="hero-texte">
                    Notre équipe de nutritionnistes vous accompagne avec des programmes alimentaires construits
                    à partir des plats que vous aimez. Nous vous promettons un suivi personnalisé, réaliste et
                    fidèle à la cuisine algérienne.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e(url('inscription/formulaire')) ?>" class="btn btn-accent btn-lg">
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> S'inscrire en ligne
                    </a>
                    <a href="#fonctionnement" class="btn btn-outline-primary btn-lg">Comment ça marche ?</a>
                </div>
                <p class="small text-body-secondary mt-3 mb-0">
                    Déjà suivi(e) ? <a href="<?= e(url('auth/connexion')) ?>">Connectez-vous à votre espace</a>.
                </p>
            </div>
            <div class="col-lg-5 d-none d-lg-block" aria-hidden="true">
                <!-- Illustration en formes CSS (aucune photo) : une assiette et des « ingrédients ». -->
                <div class="illustration-assiette">
                    <span class="forme forme-assiette"></span>
                    <span class="forme forme-feuille"><i class="bi bi-flower1"></i></span>
                    <span class="forme forme-epice"></span>
                    <span class="forme forme-pastille forme-pastille-1"><i class="bi bi-heart-pulse"></i> Suivi</span>
                    <span class="forme forme-pastille forme-pastille-2"><i class="bi bi-calendar-check"></i> Programme</span>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-publique" id="services" aria-labelledby="titreServices">
    <div class="container">
        <h2 class="titre-section" id="titreServices">Nos services</h2>
        <p class="intro-section">Tout ce qu'il faut pour manger mieux, sans renoncer aux plats de chez nous.</p>
        <div class="row g-3">
            <?php foreach ($services as [$icone, $titreService, $texte]): ?>
                <div class="col-sm-6 col-lg-3">
                    <article class="carte carte-service h-100">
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
        <h2 class="titre-section" id="titreFonctionnement">Comment ça marche</h2>
        <p class="intro-section">Trois étapes, et vous voilà accompagné(e).</p>
        <ol class="row g-3 etapes-publiques list-unstyled mb-0">
            <?php foreach ($etapes as $numero => [$icone, $titreEtape, $texte]): ?>
                <li class="col-md-4">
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
        <h2 class="titre-section" id="titreEquipe">Notre équipe</h2>
        <p class="intro-section">Des nutritionnistes diplômés, à votre écoute.</p>
        <?php if ($equipe === []): ?>
            <p class="text-body-secondary">La présentation de l'équipe sera bientôt disponible.</p>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($equipe as $membre): ?>
                    <div class="col-sm-6 col-lg-4">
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
        <h2 class="titre-section" id="titreContact">Horaires et contact</h2>
        <div class="row g-3">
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
