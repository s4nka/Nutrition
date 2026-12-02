<?php
/**
 * Espace patient — page d'attente d'une personne inscrite en ligne (RG22), tant qu'aucun
 * nutritionniste ne lui est attribué :
 * - inscription en attente : « Votre inscription est en cours de traitement… », la suite, le contact ;
 * - inscription refusée : la réponse du chef, le contact ; le compte reste consultable.
 * Variables : $patient (Patient), $inscription (?Demande : la demande d'inscription).
 */
use App\Core\Format;

$refusee = $patient->estInscriptionRefusee();
?>
<h1 class="titre-page mb-1">Bienvenue, <?= e($patient->getPrenom()) ?> !</h1>

<?php if ($refusee): ?>
    <section class="carte carte-attente carte-attente-refus mb-3" aria-labelledby="titreDecision">
        <h2 class="h5" id="titreDecision"><i class="bi bi-x-circle me-1" aria-hidden="true"></i> Votre inscription n'a pas été acceptée</h2>
        <?php if ($inscription !== null && $inscription->getReponse() !== null): ?>
            <p class="small fw-semibold mb-1">
                Réponse de <?= e($inscription->getTraiteeParNom()) ?>, le <?= e(Format::date(substr((string) $inscription->getDateTraitement(), 0, 10))) ?>
            </p>
            <div class="bloc-reponse bloc-reponse-refus texte-multiligne mb-3"><?= e($inscription->getReponse()) ?></div>
        <?php endif; ?>
        <p class="mb-0">
            Votre compte est conservé, en consultation seulement. Pour en parler ou prendre rendez-vous
            directement à la clinique, contactez-nous (coordonnées ci-dessous).
        </p>
    </section>
<?php else: ?>
    <section class="carte carte-attente mb-3" aria-labelledby="titreAttente">
        <h2 class="h5" id="titreAttente"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i> Votre inscription est en cours de traitement</h2>
        <p class="mb-0">
            Merci pour votre confiance. Le responsable de la clinique va étudier votre inscription
            et vous attribuer un nutritionniste, en général sous deux jours ouvrables.
        </p>
    </section>

    <section class="carte mb-3" aria-labelledby="titreSuite">
        <h2 class="h5 mb-3" id="titreSuite">Et ensuite ?</h2>
        <ol class="etapes-attente list-unstyled mb-0">
            <li class="etape-faite">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <span><strong>Inscription reçue</strong>
                    <span class="d-block small text-body-secondary">le <?= e(Format::dateHeure((string) ($inscription?->getDateCreation() ?? $patient->getDateCreation()))) ?></span></span>
            </li>
            <li>
                <i class="bi bi-person-check" aria-hidden="true"></i>
                <span><strong>Un nutritionniste vous est attribué</strong>
                    <span class="d-block small text-body-secondary">
                        <?php if ($inscription !== null && $inscription->getNutritionnisteSouhaiteNom() !== null): ?>
                            Votre souhait : <?= e($inscription->getNutritionnisteSouhaiteNom()) ?> (selon ses disponibilités).
                        <?php else: ?>
                            Vous n'avez pas indiqué de préférence.
                        <?php endif; ?>
                    </span></span>
            </li>
            <li>
                <i class="bi bi-telephone" aria-hidden="true"></i>
                <span><strong>Il vous appelle pour la première consultation</strong>
                    <span class="d-block small text-body-secondary">au <?= e($patient->getTelephone() ?? Format::INCONNU) ?></span></span>
            </li>
            <li>
                <i class="bi bi-calendar-check" aria-hidden="true"></i>
                <span><strong>Votre programme apparaît ici</strong>
                    <span class="d-block small text-body-secondary">avec vos repas du jour, à renseigner au fil des jours.</span></span>
            </li>
        </ol>
    </section>
<?php endif; ?>

<section class="carte mb-3" aria-labelledby="titreContact">
    <h2 class="h5 mb-3" id="titreContact"><i class="bi bi-geo-alt text-primary me-1" aria-hidden="true"></i> Contacter la clinique</h2>
    <dl class="liste-infos mb-0">
        <dt>Téléphone</dt>
        <dd><?= e(CLINIQUE_TELEPHONE) ?></dd>
        <dt>E-mail</dt>
        <dd><?= e(CLINIQUE_EMAIL) ?></dd>
        <dt>Adresse</dt>
        <dd><?= e(CLINIQUE_ADRESSE) ?></dd>
        <?php foreach (CLINIQUE_HORAIRES as $jours => $horaire): ?>
            <dt><?= e($jours) ?></dt>
            <dd><?= e($horaire) ?></dd>
        <?php endforeach; ?>
    </dl>
</section>

<p class="small text-body-secondary">
    Votre demande d'inscription est aussi visible dans <a href="<?= e(url('patient/demandes')) ?>">Mes demandes</a>.
</p>
