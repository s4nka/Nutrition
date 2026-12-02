<?php
/**
 * Page d'une demande (chef uniquement, RG18) : le patient, son nutritionniste actuel, le message,
 * ses demandes précédentes, l'historique de ses nutritionnistes, et les actions (RG20) :
 * « Accepter et réaffecter » (changement), « Accepter » (signalement, autre), « Refuser » (réponse obligatoire).
 * Variables : $demande, $patient, $referent (?Nutritionniste), $autresDemandes (Demande[]),
 *             $affectations (Affectation[]), $choixNutritionnistes (Nutritionniste[] : actifs, sauf l'actuel),
 *             $preselection (?int : souhait du patient s'il est possible), $souhaitIndisponible (bool).
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\Demande;

$d = $demande;
$p = $patient;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Demandes des patients', 'demandes/liste'],
    [$p->getNomComplet(), null],
];
?>
<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
    <div>
        <p class="small text-body-secondary mb-1">
            <i class="bi bi-<?= e($d->getIconeType()) ?> me-1" aria-hidden="true"></i><?= e($d->getLibelleType()) ?>
            · envoyée le <?= e(Format::dateHeure($d->getDateCreation())) ?>
        </p>
        <h1 class="titre-page mb-0"><?= $d->estInscription() ? 'Inscription de' : 'Demande de' ?> <?= e($p->getNomComplet()) ?></h1>
    </div>
    <span class="badge badge-etat fs-6 <?= e($d->getClasseStatut()) ?>"><?= e($d->getLibelleStatut()) ?></span>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="carte mb-4">
            <?php if ($d->estInscription()): ?>
                <h2 class="h5 mb-3"><i class="bi bi-chat-quote text-primary me-1" aria-hidden="true"></i> Motif de consultation</h2>
                <?php if ($d->getMotif() === ''): ?>
                    <p class="text-body-secondary mb-0">Aucun motif indiqué : il sera précisé lors de la première consultation.</p>
                <?php else: ?>
                    <div class="bloc-message texte-multiligne"><?= e($d->getMotif()) ?></div>
                <?php endif; ?>
                <p class="small text-body-secondary mt-3 mb-0"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                    Inscription en ligne ; consentement au traitement des données (loi n° 18-07) donné le
                    <?= e(Format::dateHeure($p->getDateConsentement())) ?>.</p>
            <?php else: ?>
                <h2 class="h5 mb-3"><i class="bi bi-chat-quote text-primary me-1" aria-hidden="true"></i> Message du patient</h2>
                <div class="bloc-message texte-multiligne"><?= e($d->getMotif()) ?></div>
            <?php endif; ?>
            <?php if ($d->attribueUnNutritionniste()): ?>
                <p class="mt-3 mb-0">
                    Nutritionniste souhaité :
                    <strong><?= e($d->getNutritionnisteSouhaiteNom() ?? 'Sans préférence') ?></strong>
                    <?php if ($souhaitIndisponible && $d->estEnAttente()): ?>
                        <span class="small text-body-secondary">(ce choix n'est plus possible : compte désactivé ou nutritionniste actuel)</span>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
            <p class="small text-body-secondary mt-3 mb-0"><i class="bi bi-lock me-1" aria-hidden="true"></i>
                <?= $referent === null
                    ? 'Confidentiel : seul(e) vous voyez cette demande.'
                    : 'Confidentiel : ' . e($referent->getNomComplet()) . ' ne voit pas cette demande.' ?></p>
        </section>

        <?php if ($d->estEnAttente()): ?>
            <section class="carte mb-4" aria-labelledby="titreAccepter">
                <?php if ($d->attribueUnNutritionniste()): ?>
                    <?php if ($d->estInscription()): ?>
                        <h2 class="h5 mb-3" id="titreAccepter"><i class="bi bi-person-check text-primary me-1" aria-hidden="true"></i> Valider l'inscription</h2>
                    <?php else: ?>
                        <h2 class="h5 mb-3" id="titreAccepter"><i class="bi bi-arrow-left-right text-primary me-1" aria-hidden="true"></i> Accepter et réaffecter</h2>
                    <?php endif; ?>
                    <?php if ($choixNutritionnistes === []): ?>
                        <p class="text-body-secondary mb-0">Aucun autre nutritionniste actif : la réaffectation est impossible pour l'instant.
                            Vous pouvez refuser la demande en expliquant pourquoi au patient.</p>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('demandes/accepter', ['id' => $d->getId()])) ?>"
                              data-confirmation="<?= $d->estInscription()
                                  ? 'Valider l\'inscription de ' . e($p->getNomComplet()) . ' et la confier au nutritionniste choisi ? Il aura accès à son dossier.'
                                  : 'Accepter la demande et confier ' . e($p->getNomComplet()) . ' au nutritionniste choisi ? ' . e($referent?->getNomComplet() ?? 'L\'ancien nutritionniste') . ' n\'aura plus accès au dossier.' ?>"
                              data-confirmation-bouton="<?= $d->estInscription() ? 'Valider l\'inscription' : 'Accepter et réaffecter' ?>">
                            <?= Csrf::champ() ?>
                            <div class="mb-3">
                                <label for="nutritionniste_id" class="form-label"><?= $d->estInscription() ? 'Nutritionniste attribué' : 'Nouveau nutritionniste' ?> <span class="obligatoire" aria-hidden="true">*</span></label>
                                <select class="form-select" id="nutritionniste_id" name="nutritionniste_id" required>
                                    <?php if ($preselection === null): ?>
                                        <option value="" selected>Choisissez…</option>
                                    <?php endif; ?>
                                    <?php foreach ($choixNutritionnistes as $n): ?>
                                        <option value="<?= e((string) $n->getId()) ?>" <?= $n->getId() === $preselection ? 'selected' : '' ?>>
                                            <?= e($n->getNomComplet()) ?><?= $n->getSpecialite() !== null ? ' — ' . e($n->getSpecialite()) : '' ?><?= $n->getId() === $d->getNutritionnisteSouhaiteId() ? ' (souhait du patient)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($referent === null): ?>
                                    <div class="form-text">Présélection : le souhait de la personne, s'il est possible. Le nutritionniste choisi
                                        aura accès au dossier et pourra lui préparer un programme.</div>
                                <?php else: ?>
                                    <div class="form-text">Actuellement suivi(e) par <?= e($referent->getNomComplet()) ?>.
                                        Le nouveau nutritionniste reprend tout le dossier, programmes passés compris ; l'ancien n'y a plus accès.</div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-3">
                                <label for="reponseAccepter" class="form-label">Réponse au patient <span class="small text-body-secondary">(facultative)</span></label>
                                <textarea class="form-control" id="reponseAccepter" name="reponse" rows="3" maxlength="<?= e((string) Demande::REPONSE_LONGUEUR_MAX) ?>"
                                          placeholder="Par exemple : C'est noté, Mme Meziane prendra contact avec vous cette semaine."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>
                                <?= $d->estInscription() ? 'Valider l\'inscription' : 'Accepter et réaffecter' ?></button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <h2 class="h5 mb-3" id="titreAccepter"><i class="bi bi-check2-circle text-primary me-1" aria-hidden="true"></i> Accepter</h2>
                    <form method="post" action="<?= e(url('demandes/accepter', ['id' => $d->getId()])) ?>"
                          data-confirmation="Marquer la demande de <?= e($p->getNomComplet()) ?> comme « <?= e($d->getType() === Demande::TYPE_SIGNALEMENT ? Demande::LIBELLE_SIGNALEMENT_ACCEPTE : Demande::STATUTS[Demande::STATUT_ACCEPTEE]) ?> » ?"
                          data-confirmation-bouton="Accepter">
                        <?= Csrf::champ() ?>
                        <div class="mb-3">
                            <label for="reponseAccepter" class="form-label">Réponse au patient <span class="small text-body-secondary">(facultative)</span></label>
                            <textarea class="form-control" id="reponseAccepter" name="reponse" rows="3" maxlength="<?= e((string) Demande::REPONSE_LONGUEUR_MAX) ?>"
                                      placeholder="Expliquez au patient ce que vous allez faire."></textarea>
                            <?php if ($d->getType() === Demande::TYPE_SIGNALEMENT): ?>
                                <div class="form-text">Le patient verra le statut « Prise en compte ».</div>
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Accepter</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="carte mb-4" aria-labelledby="titreRefuser">
                <h2 class="h5 mb-3" id="titreRefuser"><i class="bi bi-x-circle text-danger me-1" aria-hidden="true"></i> Refuser</h2>
                <form method="post" action="<?= e(url('demandes/refuser', ['id' => $d->getId()])) ?>"
                      data-confirmation="Refuser la demande de <?= e($p->getNomComplet()) ?> ? Le patient verra votre réponse."
                      data-confirmation-bouton="Refuser la demande" data-confirmation-style="danger">
                    <?= Csrf::champ() ?>
                    <div class="mb-3">
                        <label for="reponseRefuser" class="form-label">Réponse au patient <span class="obligatoire" aria-hidden="true">*</span></label>
                        <textarea class="form-control" id="reponseRefuser" name="reponse" rows="3" required maxlength="<?= e((string) Demande::REPONSE_LONGUEUR_MAX) ?>"
                                  placeholder="Expliquez au patient la raison du refus." aria-describedby="aideRefus"></textarea>
                        <div id="aideRefus" class="form-text">Obligatoire : le patient doit savoir pourquoi sa demande est refusée.</div>
                    </div>
                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-x-lg me-1" aria-hidden="true"></i> Refuser</button>
                </form>
            </section>
        <?php else: ?>
            <section class="carte mb-4">
                <h2 class="h5 mb-3"><i class="bi bi-check2-all text-primary me-1" aria-hidden="true"></i> Décision</h2>
                <p class="mb-2">
                    <span class="badge badge-etat <?= e($d->getClasseStatut()) ?>"><?= e($d->getLibelleStatut()) ?></span>
                    par <?= e($d->getTraiteeParNom()) ?>, le <?= e(Format::dateHeure($d->getDateTraitement())) ?>
                </p>
                <?php if ($d->getReponse() !== null): ?>
                    <p class="small fw-semibold mb-1">Réponse envoyée au patient</p>
                    <div class="<?= $d->getStatut() === Demande::STATUT_REFUSEE ? 'bloc-reponse bloc-reponse-refus' : 'bloc-reponse' ?> texte-multiligne"><?= e($d->getReponse()) ?></div>
                <?php else: ?>
                    <p class="small text-body-secondary mb-0">Aucune réponse écrite.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>

    <div class="col-lg-5">
        <section class="carte mb-4">
            <h2 class="h5 mb-3"><i class="bi bi-person-vcard text-primary me-1" aria-hidden="true"></i> Patient</h2>
            <dl class="liste-infos mb-3">
                <dt>Nom</dt>
                <dd><?= e($p->getNomComplet()) ?></dd>
                <dt>Âge</dt>
                <dd><?= e((string) $p->getAge()) ?> ans</dd>
                <dt>E-mail</dt>
                <dd><?= e($p->getEmail()) ?></dd>
                <dt>Téléphone</dt>
                <dd><?= e($p->getTelephone() ?? Format::INCONNU) ?></dd>
                <dt>Compte</dt>
                <dd><?= $p->estActif() ? '<span class="badge badge-etat badge-actif">Actif</span>' : '<span class="badge badge-etat badge-inactif">Désactivé</span>' ?></dd>
                <dt>Suivi(e) par</dt>
                <dd><strong><?= e($referent?->getNomComplet() ?? 'Aucun nutritionniste pour l\'instant') ?></strong></dd>
            </dl>
            <a href="<?= e(url('patients/voir', ['id' => $p->getId()])) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-folder2-open me-1" aria-hidden="true"></i> Ouvrir le dossier
            </a>
        </section>

        <section class="carte mb-4">
            <h2 class="h5 mb-3"><i class="bi bi-envelope text-primary me-1" aria-hidden="true"></i> Demandes précédentes</h2>
            <?php if ($autresDemandes === []): ?>
                <p class="text-body-secondary mb-0">C'est la première demande de ce patient.</p>
            <?php else: ?>
                <ul class="liste-programmes">
                    <?php foreach ($autresDemandes as $autre): ?>
                        <li>
                            <span>
                                <a href="<?= e(url('demandes/voir', ['id' => $autre->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($autre->getLibelleType()) ?></a>
                                <span class="d-block small text-body-secondary">Envoyée le <?= e(Format::date(substr($autre->getDateCreation(), 0, 10))) ?></span>
                            </span>
                            <span class="badge badge-etat <?= e($autre->getClasseStatut()) ?>"><?= e($autre->getLibelleStatut()) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="carte">
            <h2 class="h5 mb-3"><i class="bi bi-people text-primary me-1" aria-hidden="true"></i> Historique des nutritionnistes</h2>
            <?php if ($affectations === []): ?>
                <p class="text-body-secondary mb-0">Aucun historique enregistré.</p>
            <?php else: ?>
                <ol class="historique-affectations">
                    <?php foreach (array_reverse($affectations) as $a): ?>
                        <li>
                            <span class="small text-body-secondary"><?= e(Format::date(substr($a->getDateAffectation(), 0, 10))) ?></span>
                            <span class="d-block">
                                <?php if ($a->estPremiereAffectation()): ?>
                                    <?= $a->getDemandeId() !== null ? 'Inscription en ligne validée' : 'Dossier créé' ?> : suivi(e) par <strong><?= e($a->getNouveauNom()) ?></strong>
                                <?php else: ?>
                                    <?= e($a->getAncienNom()) ?> <i class="bi bi-arrow-right" aria-hidden="true"></i><span class="visually-hidden">vers</span>
                                    <strong><?= e($a->getNouveauNom()) ?></strong>
                                <?php endif; ?>
                            </span>
                            <span class="d-block small text-body-secondary">par <?= e($a->getEffectueeParNom()) ?>
                                <?= $a->getDemandeId() === $d->getId() ? '· suite à cette demande' : ($a->getDemandeId() !== null ? '· suite à une demande du patient' : '') ?></span>
                            <?php if ($a->getNote() !== null): ?>
                                <span class="d-block small note-interne texte-multiligne"><i class="bi bi-lock me-1" aria-hidden="true"></i>Note interne : <?= e($a->getNote()) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>
</div>
