<?php
/**
 * Tableau de bord de l'équipe (cahier des charges §3.8).
 * Variables : $estGlobal (chef : toute la clinique), $nbPatients, $nbProgrammes, $adhesionMoyenne (float|null),
 *             $nbCommentaires, $programmesSeTerminant, $commentaires, $patientsSansProgramme,
 *             $parNutritionniste et $graphique (chef seulement), $nbNutritionnistesActifs,
 *             $nbDemandesEnAttente (chef : demandes des patients en attente, calculé par Controller::render()),
 *             $nbInscriptionsEnAttente (chef : dont les inscriptions en ligne, RG22),
 *             $nbEnAttenteReponse, $enAttenteReponse (Programme[]), $nbARevoir,
 *             $aRevoir (liste de ['programme' => Programme, 'retour' => ?RetourProgramme]) : phase 8C.
 * Toutes les valeurs viennent de la base (TableauDeBord) : aucune donnée fictive.
 */
use App\Core\Format;
use App\Models\RepasProgramme;
use App\Models\SuiviRepas;
use App\Models\TableauDeBord;

$aujourdhui = new DateTimeImmutable('today');
$pluriel = fn (int $n, string $singulier, string $plurielTexte): string => $n > 1 ? $plurielTexte : $singulier;
// Chef : 5 indicateurs sur une ligne (col-xl = largeurs égales) ; nutritionniste : 4.
$colonneIndicateur = $estGlobal ? 'col-6 col-xl' : 'col-6 col-xl-3';

/** Échéance lisible : « aujourd'hui », « demain », « dans 3 jours ». */
$echeance = function (int $jours): string {
    if ($jours === 0) {
        return 'aujourd\'hui';
    }
    return $jours === 1 ? 'demain' : 'dans ' . $jours . ' jours';
};
?>
<div class="tableau-bord-vivant">
<section class="bandeau-accueil mb-4 entree">
    <div class="bandeau-texte">
        <p class="mb-1 text-uppercase small fw-semibold bandeau-date"><?= e(Format::majuscule(Format::dateLongue($aujourdhui))) ?></p>
        <h1 class="h3 mb-2"><?= e(Format::salutation()) ?>, <?= e($utilisateurConnecte->getPrenom()) ?> !</h1>
        <p class="mb-0 bandeau-sous-titre">
            <?= $estGlobal ? 'Voici l\'activité de toute la clinique.' : 'Voici l\'activité de vos patients.' ?>
        </p>
    </div>
    <!-- Illustration originale (décorative) : une assiette et deux feuilles qui flottent. -->
    <svg class="bandeau-illustration" viewBox="0 0 260 200" aria-hidden="true" focusable="false">
        <circle cx="160" cy="104" r="78" fill="#FFFFFF" opacity=".14"/>
        <circle cx="160" cy="104" r="58" fill="#FFFFFF" opacity=".16"/>
        <g class="flotte">
            <circle cx="160" cy="104" r="40" fill="#F6C66B"/>
            <circle cx="146" cy="94" r="9" fill="#F08A3C"/>
            <circle cx="174" cy="114" r="8" fill="#5FA052"/>
            <circle cx="168" cy="88" r="5" fill="#EBCB8F"/>
            <circle cx="150" cy="118" r="5" fill="#EBCB8F"/>
        </g>
        <g class="flotte flotte-2">
            <path d="M42 70c4-30 30-48 62-44-4 32-30 50-62 44z" fill="#8FD3AE"/>
            <path d="M46 68c16-14 32-26 54-38" fill="none" stroke="#1F5E45" stroke-width="2.5" stroke-linecap="round" opacity=".5"/>
        </g>
        <g class="flotte flotte-3">
            <path d="M226 168c-22-6-34-26-28-50 22 6 34 26 28 50z" fill="#F6C66B" opacity=".85"/>
        </g>
    </svg>
</section>

<h2 class="h5 mb-3"><?= $estGlobal ? 'La clinique en chiffres' : 'Mon activité' ?></h2>
<div class="row g-3 mb-4 rangee-indicateurs">
    <div class="<?= e($colonneIndicateur) ?>">
        <a class="carte carte-indicateur h-100" href="<?= e(url('patients/liste')) ?>">
            <span class="indicateur-icone"><i class="bi bi-person-vcard" aria-hidden="true"></i></span>
            <span>
                <span class="indicateur-valeur"><?= e((string) $nbPatients) ?></span>
                <span class="indicateur-libelle"><?= $pluriel($nbPatients, 'Patient actif', 'Patients actifs') ?></span>
            </span>
        </a>
    </div>
    <div class="<?= e($colonneIndicateur) ?>">
        <a class="carte carte-indicateur h-100" href="<?= e(url('programmes/liste', ['statut' => 'actif'])) ?>">
            <span class="indicateur-icone"><i class="bi bi-calendar-check" aria-hidden="true"></i></span>
            <span>
                <span class="indicateur-valeur"><?= e((string) $nbProgrammes) ?></span>
                <span class="indicateur-libelle"><?= $pluriel($nbProgrammes, 'Programme actif', 'Programmes actifs') ?></span>
            </span>
        </a>
    </div>
    <div class="<?= e($colonneIndicateur) ?>">
        <div class="carte carte-indicateur h-100">
            <span class="indicateur-icone indicateur-icone-ambre"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
            <span>
                <span class="indicateur-valeur">
                    <?php if ($adhesionMoyenne === null): ?>
                        <span class="valeur-inconnue" title="Aucun repas prévu jusqu'à aujourd'hui dans les programmes actifs">—</span>
                    <?php else: ?>
                        <?= e(Format::pourcentage($adhesionMoyenne)) ?>
                    <?php endif; ?>
                </span>
                <span class="indicateur-libelle">Adhérence moyenne des programmes actifs</span>
            </span>
        </div>
    </div>
    <div class="<?= e($colonneIndicateur) ?>">
        <a class="carte carte-indicateur h-100" href="#derniers-commentaires">
            <span class="indicateur-icone indicateur-icone-ambre"><i class="bi bi-chat-left-text" aria-hidden="true"></i></span>
            <span>
                <span class="indicateur-valeur"><?= e((string) $nbCommentaires) ?></span>
                <span class="indicateur-libelle"><?= $pluriel($nbCommentaires, 'Commentaire', 'Commentaires') ?> des <?= e((string) TableauDeBord::JOURS_COMMENTAIRES) ?> derniers jours</span>
            </span>
        </a>
    </div>
    <?php if ($estGlobal): ?>
        <div class="<?= e($colonneIndicateur) ?>">
            <a class="carte carte-indicateur h-100" href="<?= e(url('demandes/liste', ['statut' => 'en_attente'])) ?>">
                <span class="indicateur-icone <?= $nbDemandesEnAttente > 0 ? 'indicateur-icone-ambre' : '' ?>"><i class="bi bi-envelope" aria-hidden="true"></i></span>
                <span>
                    <span class="indicateur-valeur"><?= e((string) $nbDemandesEnAttente) ?></span>
                    <span class="indicateur-libelle"><?= $pluriel($nbDemandesEnAttente, 'Demande en attente', 'Demandes en attente') ?></span>
                    <?php if ($nbInscriptionsEnAttente > 0): ?>
                        <span class="d-block small text-body-secondary">dont <?= e((string) $nbInscriptionsEnAttente) ?>
                            <?= $pluriel($nbInscriptionsEnAttente, 'inscription', 'inscriptions') ?></span>
                    <?php endif; ?>
                </span>
            </a>
        </div>
    <?php endif; ?>
</div>

<h2 class="h5 mb-3">Actions rapides</h2>
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <a class="carte carte-raccourci h-100" href="<?= e(url('patients/creer')) ?>">
            <i class="bi bi-person-plus" aria-hidden="true"></i>
            <span><strong>Nouveau patient</strong><br><span class="small text-body-secondary">Créer un dossier et ses identifiants</span></span>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a class="carte carte-raccourci h-100" href="<?= e(url('recettes/creer')) ?>">
            <i class="bi bi-journal-plus" aria-hidden="true"></i>
            <span><strong>Nouvelle recette</strong><br><span class="small text-body-secondary">Ses apports sont calculés automatiquement</span></span>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a class="carte carte-raccourci h-100" href="<?= e(url('recherche/repas')) ?>">
            <i class="bi bi-search" aria-hidden="true"></i>
            <span><strong>Rechercher un repas</strong><br><span class="small text-body-secondary">Par énergie, protéines, sel…</span></span>
        </a>
    </div>
    <?php if ($estGlobal): ?>
        <div class="col-md-6 col-xl-3">
            <a class="carte carte-raccourci h-100" href="<?= e(url('nutritionnistes/creer')) ?>">
                <i class="bi bi-person-badge" aria-hidden="true"></i>
                <span><strong>Ajouter un nutritionniste</strong><br><span class="small text-body-secondary">Créer le compte d'un membre de l'équipe</span></span>
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Phase 8C : programmes en cours d'examen par le patient -->
<div class="row g-4 mb-4">
    <div class="col-xl-6">
        <section class="carte h-100" id="programmes-en-attente">
            <h2 class="h5 mb-3">
                <i class="bi bi-envelope-paper text-primary me-1" aria-hidden="true"></i> Programmes en attente de réponse
                <span class="badge badge-categorie ms-1"><?= e((string) $nbEnAttenteReponse) ?></span>
            </h2>
            <?php if ($enAttenteReponse === []): ?>
                <p class="text-body-secondary mb-0">Aucune proposition n'attend la réponse d'un patient.</p>
            <?php else: ?>
                <ul class="liste-tableau-bord">
                    <?php foreach ($enAttenteReponse as $p): ?>
                        <li>
                            <div class="me-auto">
                                <a href="<?= e(url('programmes/voir', ['id' => $p->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($p->getTitre()) ?></a>
                                <span class="d-block small text-body-secondary"><?= e($p->getPatientNom()) ?></span>
                            </div>
                            <span class="small text-body-secondary text-end">proposé le <?= e(Format::date($p->getDateProposition())) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($nbEnAttenteReponse > count($enAttenteReponse)): ?>
                    <a href="<?= e(url('programmes/liste', ['statut' => 'propose'])) ?>" class="small">Voir les <?= e((string) $nbEnAttenteReponse) ?> programmes</a>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="carte h-100" id="programmes-a-revoir">
            <h2 class="h5 mb-3">
                <i class="bi bi-exclamation-circle text-primary me-1" aria-hidden="true"></i> Programmes à revoir
                <span class="badge <?= $nbARevoir > 0 ? 'text-bg-warning' : 'badge-categorie' ?> ms-1"><?= e((string) $nbARevoir) ?></span>
            </h2>
            <?php if ($aRevoir === []): ?>
                <p class="text-body-secondary mb-0">Aucun patient n'a demandé de modifications.</p>
            <?php else: ?>
                <ul class="liste-tableau-bord">
                    <?php foreach ($aRevoir as $ligne): ?>
                        <?php [$p, $retour] = [$ligne['programme'], $ligne['retour']]; ?>
                        <li>
                            <div class="me-auto">
                                <a href="<?= e(url('programmes/voir', ['id' => $p->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($p->getTitre()) ?></a>
                                <span class="d-block small text-body-secondary">
                                    <?= e($p->getPatientNom()) ?>
                                    <?php if ($retour !== null && $retour->getAvis() !== []): ?>
                                        · <?= e((string) count($retour->getAvis())) ?> plat<?= count($retour->getAvis()) > 1 ? 's' : '' ?> signalé<?= count($retour->getAvis()) > 1 ? 's' : '' ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($retour !== null): ?>
                                <span class="small text-body-secondary text-end">demande du <?= e(Format::date($retour->getDateRetour())) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($nbARevoir > count($aRevoir)): ?>
                    <a href="<?= e(url('programmes/liste', ['statut' => 'a_revoir'])) ?>" class="small">Voir les <?= e((string) $nbARevoir) ?> programmes</a>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Programmes se terminant bientôt -->
    <div class="col-xl-6">
        <section class="carte h-100">
            <h2 class="h5 mb-3"><i class="bi bi-hourglass-split text-primary me-1" aria-hidden="true"></i> Programmes se terminant dans les <?= e((string) TableauDeBord::JOURS_FIN_PROCHE) ?> jours</h2>
            <?php if ($programmesSeTerminant === []): ?>
                <p class="text-body-secondary mb-0">Aucun programme actif ne se termine dans les <?= e((string) TableauDeBord::JOURS_FIN_PROCHE) ?> prochains jours.</p>
            <?php else: ?>
                <ul class="liste-tableau-bord">
                    <?php foreach ($programmesSeTerminant as $p): ?>
                        <li>
                            <div class="me-auto">
                                <a href="<?= e(url('programmes/voir', ['id' => $p['id']])) ?>" class="fw-semibold text-decoration-none"><?= e($p['titre']) ?></a>
                                <span class="d-block small text-body-secondary">
                                    <?= e($p['patient_nom']) ?><?= $estGlobal ? ' · suivi par ' . e($p['nutritionniste_nom']) : '' ?>
                                </span>
                            </div>
                            <div class="text-end">
                                <span class="badge <?= $p['jours_restants'] <= 1 ? 'text-bg-warning' : 'badge-categorie' ?>">
                                    Fin <?= e($echeance($p['jours_restants'])) ?>
                                </span>
                                <span class="d-block small text-body-secondary mt-1">
                                    le <?= e(Format::date($p['date_fin'])) ?> · adhésion
                                    <?= $p['taux'] === null ? '<span class="valeur-inconnue" title="Aucun repas prévu jusqu\'à aujourd\'hui">—</span>' : e(Format::pourcentage($p['taux'])) ?>
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <!-- Derniers commentaires des patients -->
    <div class="col-xl-6">
        <section class="carte h-100" id="derniers-commentaires">
            <h2 class="h5 mb-3"><i class="bi bi-chat-quote text-primary me-1" aria-hidden="true"></i> Derniers commentaires des patients</h2>
            <?php if ($commentaires === []): ?>
                <p class="text-body-secondary mb-0">Aucun commentaire pour l'instant. Les patients peuvent en laisser un en renseignant leurs repas.</p>
            <?php else: ?>
                <ul class="liste-tableau-bord">
                    <?php foreach ($commentaires as $c): ?>
                        <li class="align-items-start">
                            <div class="me-auto">
                                <a href="<?= e(url('programmes/suivi', ['id' => $c['programme_id']])) ?>" class="fw-semibold text-decoration-none"><?= e($c['patient_nom']) ?></a>
                                <span class="d-block small text-body-secondary">
                                    <?= e(RepasProgramme::TYPES[$c['type_repas']] ?? $c['type_repas']) ?> du <?= e(Format::date($c['date_repas'])) ?> — <?= e($c['recette_nom']) ?>
                                </span>
                                <blockquote class="commentaire-patient mb-0">« <?= e($c['commentaire']) ?> »</blockquote>
                            </div>
                            <div class="text-end">
                                <span class="badge badge-suivi badge-suivi-<?= e($c['statut']) ?>"><?= e(SuiviRepas::STATUTS[$c['statut']] ?? $c['statut']) ?></span>
                                <span class="d-block small text-body-secondary mt-1"><?= e(Format::dateHeure($c['date_saisie'])) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Patients sans programme actif -->
<section class="carte mb-4">
    <h2 class="h5 mb-3"><i class="bi bi-person-exclamation text-primary me-1" aria-hidden="true"></i> Patients sans programme actif</h2>
    <?php if ($patientsSansProgramme === []): ?>
        <p class="text-body-secondary mb-0">
            <?= $nbPatients === 0 ? 'Aucun patient pour l\'instant.' : 'Tous les patients actifs ont un programme actif.' ?>
        </p>
        <?php if ($nbPatients === 0): ?>
            <a href="<?= e(url('patients/creer')) ?>" class="btn btn-primary btn-sm mt-2"><i class="bi bi-person-plus me-1" aria-hidden="true"></i> Créer un patient</a>
        <?php endif; ?>
    <?php else: ?>
        <ul class="liste-tableau-bord liste-tableau-bord-colonnes">
            <?php foreach ($patientsSansProgramme as $p): ?>
                <li>
                    <div class="me-auto">
                        <a href="<?= e(url('patients/voir', ['id' => $p['id']])) ?>" class="fw-semibold text-decoration-none"><?= e($p['nom']) ?></a>
                        <span class="d-block small text-body-secondary">
                            <?= $p['nb_brouillons'] > 0
                                ? e($p['nb_brouillons'] . ' brouillon' . ($p['nb_brouillons'] > 1 ? 's' : '') . ' en préparation')
                                : 'Aucun programme en préparation' ?><?= $estGlobal ? ' · ' . e($p['nutritionniste_nom']) : '' ?>
                        </span>
                    </div>
                    <?php if ($p['brouillon_id'] !== null): ?>
                        <a href="<?= e(url('programmes/voir', ['id' => $p['brouillon_id']])) ?>" class="btn btn-outline-primary btn-sm">Reprendre le brouillon</a>
                    <?php else: ?>
                        <a href="<?= e(url('programmes/creer', ['patient' => $p['id']])) ?>" class="btn btn-outline-primary btn-sm">Créer un programme</a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if ($estGlobal): ?>
    <!-- Chef : indicateurs ventilés par nutritionniste -->
    <section class="carte mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
            <h2 class="h5 mb-0"><i class="bi bi-people text-primary me-1" aria-hidden="true"></i> Activité par nutritionniste</h2>
            <a href="<?= e(url('nutritionnistes/liste')) ?>" class="small"><?= e((string) $nbNutritionnistesActifs) ?> nutritionniste<?= $nbNutritionnistesActifs > 1 ? 's' : '' ?> actif<?= $nbNutritionnistesActifs > 1 ? 's' : '' ?> — gérer l'équipe</a>
        </div>
        <div class="row g-4">
            <div class="col-xl-7">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Nutritionniste</th>
                                <th scope="col" class="text-end">Patients actifs</th>
                                <th scope="col" class="text-end">Programmes actifs</th>
                                <th scope="col" class="text-end">Adhérence moyenne</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($parNutritionniste as $n): ?>
                                <tr>
                                    <th scope="row" class="fw-semibold">
                                        <?= e($n['nom']) ?>
                                        <?php if ($n['chef']): ?><span class="badge badge-role badge-chef ms-1">Chef</span><?php endif; ?>
                                        <?php if (!$n['actif']): ?><span class="badge text-bg-secondary ms-1">Désactivé</span><?php endif; ?>
                                    </th>
                                    <td class="text-end"><a href="<?= e(url('patients/liste', ['nutritionniste' => $n['id']])) ?>"><?= e((string) $n['patients']) ?></a></td>
                                    <td class="text-end"><?= e((string) $n['programmes']) ?></td>
                                    <td class="text-end">
                                        <?= $n['adhesion'] === null
                                            ? '<span class="valeur-inconnue" title="Aucun programme actif avec des repas prévus jusqu\'à aujourd\'hui">—</span>'
                                            : e(Format::pourcentage($n['adhesion'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="small text-body-secondary mt-2 mb-0">Adhérence moyenne = moyenne des taux d'adhésion (RG13) des programmes actifs qui ont déjà des repas prévus.</p>
            </div>
            <div class="col-xl-5">
                <h3 class="h6 text-body-secondary">Adhérence moyenne par nutritionniste</h3>
                <div class="zone-graphique zone-graphique-tableau-bord">
                    <canvas id="graphiqueAdhesion" role="img" aria-label="Diagramme en barres de l'adhérence moyenne par nutritionniste (les valeurs figurent dans le tableau)"></canvas>
                </div>
            </div>
        </div>
    </section>
    <?php // Données du graphique. JSON_HEX_* : rien ne peut refermer la balise <script>. ?>
    <script type="application/json" id="donneesTableauDeBord"><?= json_encode($graphique, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
</div>
