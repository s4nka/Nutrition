<?php
/**
 * Page d'accueil publique de la clinique (phase 8B, interactive depuis la phase 8F).
 *
 * Sections : démonstration « Composez votre assiette » (hero), chiffres, « Du plat aux chiffres »
 * (le calcul expliqué au défilement), fonctionnalités (grille « bento »), plats analysés (bandeau
 * défilant), l'application sur téléphone et ordinateur, nos services, comment ça marche, équipe,
 * questions fréquentes, horaires et contact, appel final.
 *
 * Variables : $equipe (Nutritionniste[] actifs), $chiffres, $plats (Vitrine::plats()),
 *             $calcul (Vitrine::detailCalcul('Couscous'), [] si la recette n'existe pas).
 * Toutes les valeurs viennent de la base : aucun avis, aucune note, aucun témoignage inventé.
 * Sans JavaScript, tout le contenu reste lisible (valeurs initiales écrites par le serveur).
 * Confidentialité : pour l'équipe, seuls le nom, le titre et la spécialité sont affichés.
 */

use App\Core\Format;
use App\Models\IllustrationPlat;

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
$questions = [
    ['Comment m\'inscrire ?', 'Cliquez sur « S\'inscrire en ligne » et remplissez le formulaire (quelques minutes). Le responsable de la clinique étudie votre demande et vous attribue un nutritionniste, qui vous contacte pour la première consultation. En attendant, votre espace vous indique où en est votre demande.'],
    ['Combien coûte un suivi ?', 'Les tarifs des consultations vous sont communiqués directement par la clinique, par téléphone ou à l\'accueil (coordonnées en bas de page). L\'espace en ligne est inclus dans votre suivi.'],
    ['Mes données de santé sont-elles protégées ?', 'Oui. Vos informations de santé (allergies, poids, commentaires) ne sont lues que par votre nutritionniste et le responsable de la clinique, conformément à la loi n° 18-07. Les autres patients et les autres nutritionnistes n\'y ont pas accès.'],
    ['J\'ai une allergie : comment est-elle prise en compte ?', 'Vous la déclarez à l\'inscription ou dans « Mon compte » (arachides, lait, gluten…). L\'application connaît les aliments de chaque famille d\'allergènes : elle avertit votre nutritionniste quand un plat en contient un, et vous le signale aussi sur la fiche du repas.'],
    ['Les programmes utilisent-ils des plats algériens ?', 'Oui. La bibliothèque compte ' . count($plats) . ' recettes, surtout des plats de chez nous (couscous, chorba frik, rechta, chakhchoukha, msemen…) et quelques plats modernes, chacune avec ses ingrédients pesés.'],
    ['Comment les apports sont-ils calculés ?', 'À partir de la table de composition Ciqual (Anses) : pour chaque ingrédient, valeur pour 100 g × quantité ÷ 100 ; on additionne les ingrédients, puis on divise par le nombre de portions. Quand une valeur manque, l\'application l\'indique (« estimation incomplète ») au lieu de l\'inventer.'],
    ['Puis-je refuser un plat de mon programme ?', 'Oui. Votre nutritionniste vous propose d\'abord le programme : vous pouvez signaler un plat qui ne vous convient pas (« Ce plat ne me convient pas ») et demander des modifications avant de l\'accepter.'],
    ['Et si je ne mange pas un repas prévu ?', 'Indiquez-le simplement (« Partiellement » ou « Non réalisé »), avec un commentaire si vous le souhaitez. Ce n\'est pas une note : cela aide votre nutritionniste à adapter votre programme.'],
];

// Plat affiché au départ dans la démonstration (sans JavaScript, c'est lui qui reste affiché).
$vedettes = array_values(array_filter($plats, fn (array $p): bool => $p['vedette'] > 0));
usort($vedettes, fn (array $a, array $b): int => $a['vedette'] <=> $b['vedette']);
$depart = $vedettes[0] ?? ($plats[0] ?? null);
$parCategorie = [];
foreach ($plats as $p) {
    $parCategorie[$p['categorie']][] = $p;
}
ksort($parCategorie);
$motsTournants = array_map(fn (array $p): string => mb_strtolower(explode(' ', $p['nom'])[0]), $vedettes);

/** Valeur d'un nutriment au format français (« — » si inconnue). */
$valeur = fn (?float $v, string $unite): string => Format::valeur($v, $unite);
/** Segment de l'anneau (pathLength = 100) : longueur et décalage. */
$segments = function (?array $repartition): array {
    $r = $repartition ?? ['proteines' => 0, 'glucides' => 0, 'lipides' => 0];
    return [
        'proteines' => [$r['proteines'], 0],
        'glucides' => [$r['glucides'], -$r['proteines']],
        'lipides' => [$r['lipides'], -($r['proteines'] + $r['glucides'])],
    ];
};
?>
<!-- ================= 1. Hero : démonstration « Composez votre assiette » ================= -->
<section class="hero-public hero-demo" id="demo" aria-labelledby="titreHero">
    <!-- Fond : maillage de dégradés qui dérive lentement (CSS, transform seulement). -->
    <div class="hero-fond" aria-hidden="true">
        <span class="tache tache-1"></span>
        <span class="tache tache-2"></span>
        <span class="tache tache-3"></span>
        <span class="tache tache-4"></span>
    </div>
    <div class="container position-relative">
        <div class="row align-items-center g-4 g-xl-5">
            <div class="col-lg-6">
                <p class="sur-titre mb-2 entree" style="--i: 0"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Clinique de nutrition à Alger</p>
                <h1 class="hero-titre" id="titreHero">
                    <span class="ligne-titre" style="--i: 1">Votre alimentation,</span>
                    <span class="ligne-titre" style="--i: 2">calculée plat par plat</span>
                    <?php // Mot qui change (décoratif) : les lecteurs d'écran lisent seulement le titre fixe ci-dessus. ?>
                    <span class="ligne-titre ligne-titre-accent mot-tournant" style="--i: 3" aria-hidden="true"
                          data-mots="<?= e(implode('|', $motsTournants)) ?>"><span class="mot-tournant-texte"><?= e($motsTournants[0] ?? 'couscous') ?></span>…</span>
                </h1>
                <p class="hero-texte entree" style="--i: 4">
                    Nos nutritionnistes construisent votre programme avec les plats que vous aimez.
                    Pour chacun, l'application calcule les apports réels, ingrédient par ingrédient,
                    à partir de la table de composition Ciqual. Essayez : choisissez un plat.
                </p>
                <div class="d-flex flex-wrap gap-2 entree" style="--i: 5">
                    <a href="<?= e(url('inscription/formulaire')) ?>" class="btn btn-accent btn-lg btn-lueur">
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> S'inscrire en ligne
                    </a>
                    <a href="#calcul" class="btn btn-outline-primary btn-lg">Comment c'est calculé ?</a>
                </div>
                <p class="small text-body-secondary mt-3 mb-0 entree" style="--i: 6">
                    Déjà suivi(e) ? <a href="<?= e(url('auth/connexion')) ?>">Connectez-vous à votre espace</a>.
                </p>
            </div>

            <div class="col-lg-6">
                <?php if ($depart !== null): ?>
                    <?php $seg = $segments($depart['repartition']); ?>
                    <section class="carte demo-assiette entree-zoom" aria-labelledby="titreDemo" data-demo
                             data-url="<?= e(url('accueil/plats-json')) ?>" data-dossier-illustrations="<?= e(BASE_URL . 'assets/img/plats/') ?>"
                             data-depart="<?= e((string) $depart['id']) ?>">
                        <span class="projecteur" aria-hidden="true"></span>
                        <div class="demo-entete">
                            <h2 class="demo-titre" id="titreDemo"><i class="bi bi-stars" aria-hidden="true"></i> Composez votre assiette</h2>
                            <span class="badge demo-badge">Données réelles</span>
                        </div>

                        <div class="demo-choix" role="radiogroup" aria-label="Plat de la démonstration">
                            <?php foreach ($vedettes as $v): ?>
                                <button type="button" class="puce-plat<?= $v['id'] === $depart['id'] ? ' active' : '' ?>" role="radio"
                                        aria-checked="<?= $v['id'] === $depart['id'] ? 'true' : 'false' ?>" data-plat="<?= e((string) $v['id']) ?>">
                                    <img src="<?= e(asset(IllustrationPlat::fichier($v['illustration']))) ?>" alt="" width="28" height="28">
                                    <span><?= e(explode(' ', $v['nom'])[0] === 'Chorba' ? $v['nom'] : explode(' ', $v['nom'])[0]) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <label for="demoAutrePlat" class="visually-hidden">Autre plat de la bibliothèque</label>
                        <select class="form-select form-select-sm demo-select" id="demoAutrePlat" data-autre-plat>
                            <option value="">Autre plat de la bibliothèque…</option>
                            <?php foreach ($parCategorie as $categorie => $liste): ?>
                                <optgroup label="<?= e($categorie) ?>">
                                    <?php foreach ($liste as $p): ?>
                                        <option value="<?= e((string) $p['id']) ?>"><?= e($p['nom']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>

                        <div class="demo-corps">
                            <img class="demo-illustration" src="<?= e(asset(IllustrationPlat::fichier($depart['illustration']))) ?>" alt=""
                                 width="120" height="120" data-demo-image>
                            <div class="demo-plat">
                                <p class="demo-nom mb-0" data-demo-nom><?= e($depart['nom']) ?></p>
                                <p class="demo-categorie mb-2" data-demo-categorie><?= e($depart['categorie']) ?></p>
                                <label for="demoPortions" class="form-label small mb-1">
                                    Portions : <strong data-demo-portions-texte><?= e(Format::portions(1.0)) ?></strong>
                                </label>
                                <input type="range" class="form-range demo-curseur" id="demoPortions" min="0.5" max="3" step="0.5" value="1"
                                       data-demo-portions aria-describedby="demoAide">
                                <div class="d-flex justify-content-between small text-body-secondary" aria-hidden="true"><span>0,5</span><span>3</span></div>
                            </div>
                        </div>

                        <div class="demo-resultats" aria-live="polite" aria-atomic="true">
                            <div class="anneau-macros" aria-hidden="true">
                                <svg viewBox="0 0 100 100">
                                    <circle class="anneau-macros-fond" cx="50" cy="50" r="40" pathLength="100"/>
                                    <?php foreach ($seg as $code => [$longueur, $decalage]): ?>
                                        <circle class="anneau-macros-part part-<?= e($code) ?>" cx="50" cy="50" r="40" pathLength="100"
                                                data-part="<?= e($code) ?>" style="stroke-dasharray: <?= e((string) $longueur) ?> 100; stroke-dashoffset: <?= e((string) $decalage) ?>"/>
                                    <?php endforeach; ?>
                                </svg>
                                <span class="anneau-macros-centre">
                                    <span class="anneau-macros-valeur" data-demo-valeur="energie"><?= e(Format::nombre($depart['valeurs']['energie'], 0)) ?></span>
                                    <span class="anneau-macros-unite">kcal</span>
                                </span>
                            </div>
                            <dl class="demo-macros">
                                <div class="visually-hidden">
                                    <dt>Énergie</dt><dd data-demo-texte="energie"><?= e($valeur($depart['valeurs']['energie'], 'kcal')) ?></dd>
                                </div>
                                <?php foreach (['proteines' => 'Protéines', 'glucides' => 'Glucides', 'lipides' => 'Lipides'] as $code => $libelle): ?>
                                    <div class="demo-macro macro-<?= e($code) ?>">
                                        <dt><span class="point-macro" aria-hidden="true"></span><?= e($libelle) ?></dt>
                                        <dd>
                                            <span data-demo-valeur="<?= e($code) ?>"><?= e(Format::nombre($depart['valeurs'][$code], 1)) ?></span> g
                                            <span class="demo-part" data-demo-part="<?= e($code) ?>"><?= $depart['repartition'] === null ? '' : e(Format::nombre($depart['repartition'][$code], 0) . ' % des kcal') ?></span>
                                        </dd>
                                    </div>
                                <?php endforeach; ?>
                            </dl>
                        </div>
                        <p class="demo-note small mb-0" id="demoAide">
                            <span data-demo-incomplet class="<?= $depart['incomplet'] ? '' : 'd-none' ?>"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Estimation incomplète (une valeur manque dans la table) · </span>
                            Une portion = 1/<span data-demo-portions-recette><?= e((string) $depart['portions_recette']) ?></span> de la recette de la clinique. Valeurs calculées à partir de la table Ciqual.
                        </p>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- ================= Chiffres (phase 8E) ================= -->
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

<!-- ================= 2. « Du plat aux chiffres » : le calcul expliqué au défilement ================= -->
<?php if ($calcul !== []): ?>
    <?php $groupes = $calcul['regroupement']; ?>
    <section class="section-publique histoire" id="calcul" aria-labelledby="titreCalcul" data-histoire>
        <div class="histoire-piste">
            <div class="histoire-scene container">
                <div class="histoire-colonne">
                <h2 class="titre-section" id="titreCalcul">Du plat aux chiffres</h2>
                <p class="intro-section">Comment l'application calcule ce que contient une portion : l'exemple réel de notre recette « <?= e($calcul['nom']) ?> ».</p>
                <ol class="histoire-legendes list-unstyled" aria-label="Les 4 étapes du calcul">
                    <li data-legende="1"><span class="histoire-numero">1</span><span><strong>Un plat</strong><br>La recette de la clinique, pour <?= e((string) $calcul['portions']) ?> portions.</span></li>
                    <li data-legende="2"><span class="histoire-numero">2</span><span><strong>Ses ingrédients, pesés</strong><br><?= e((string) count($calcul['ingredients'])) ?> ingrédients, chacun avec sa quantité crue.</span></li>
                    <li data-legende="3"><span class="histoire-numero">3</span><span><strong>Valeur pour 100 g × quantité ÷ 100</strong><br>L'énergie de chaque ingrédient, d'après la table Ciqual.</span></li>
                    <li data-legende="4"><span class="histoire-numero">4</span><span><strong>On additionne, puis ÷ <?= e((string) $calcul['portions']) ?></strong><br>Et on obtient les apports d'une portion.</span></li>
                </ol>
                </div>

                <div class="histoire-etapes">
                    <!-- Étape 1 : le plat -->
                    <div class="histoire-etape" data-etape="1">
                        <h3 class="visually-hidden">Étape 1 : un plat</h3>
                        <div class="histoire-plat">
                            <img src="<?= e(asset(IllustrationPlat::fichier($calcul['illustration']))) ?>" alt="<?= e($calcul['nom']) ?>" width="220" height="220">
                            <p class="histoire-plat-nom"><?= e($calcul['nom']) ?></p>
                            <p class="small text-body-secondary mb-0">Recette pour <?= e((string) $calcul['portions']) ?> portions</p>
                        </div>
                    </div>

                    <!-- Étape 2 : les ingrédients -->
                    <div class="histoire-etape" data-etape="2">
                        <h3 class="visually-hidden">Étape 2 : les ingrédients</h3>
                        <ul class="histoire-ingredients list-unstyled">
                            <?php foreach ($calcul['ingredients'] as $rang => $ing): ?>
                                <li style="--i: <?= e((string) $rang) ?>; --angle: <?= e((string) round($rang * 360 / max(1, count($calcul['ingredients'])))) ?>deg" title="<?= e($ing['nom_complet']) ?>">
                                    <span class="ingredient-nom"><?= e($ing['nom']) ?></span>
                                    <span class="ingredient-quantite"><?= e(Format::quantite($ing['quantite'], $ing['unite'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <!-- Étape 3 : valeur pour 100 g × quantité ÷ 100 -->
                    <div class="histoire-etape" data-etape="3">
                        <h3 class="visually-hidden">Étape 3 : l'énergie de chaque ingrédient</h3>
                        <table class="table table-sm histoire-tableau mb-0">
                            <caption class="visually-hidden">Énergie apportée par les ingrédients de la recette</caption>
                            <thead>
                                <tr><th scope="col">Ingrédient</th><th scope="col" class="text-end">pour 100 g</th><th scope="col" class="text-end">× quantité ÷ 100</th><th scope="col" class="text-end">=</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groupes['principaux'] as $rang => $ing): ?>
                                    <tr style="--i: <?= e((string) $rang) ?>">
                                        <th scope="row"><?= e($ing['nom']) ?></th>
                                        <td class="text-end"><?= e($valeur($ing['pour_100'], 'kcal')) ?></td>
                                        <td class="text-end">× <?= e(Format::quantite($ing['quantite'], $ing['unite'])) ?> ÷ 100</td>
                                        <td class="text-end fw-bold"><?= e($valeur($ing['contribution'], 'kcal')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($groupes['autres']['nombre'] > 0): ?>
                                    <tr style="--i: <?= e((string) count($groupes['principaux'])) ?>" class="histoire-autres">
                                        <th scope="row">+ <?= e((string) $groupes['autres']['nombre']) ?> autres ingrédients</th>
                                        <td></td><td></td>
                                        <td class="text-end fw-bold"><?= e($valeur($groupes['autres']['contribution'], 'kcal')) ?></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Étape 4 : total puis par portion -->
                    <div class="histoire-etape" data-etape="4">
                        <h3 class="visually-hidden">Étape 4 : le total et la portion</h3>
                        <div class="histoire-total">
                            <p class="histoire-total-ligne">
                                <span class="histoire-total-libelle">Total de la recette</span>
                                <span class="histoire-total-valeur" data-compteur><?= e($valeur($calcul['total'], 'kcal')) ?></span>
                            </p>
                            <p class="histoire-division" aria-hidden="true">÷ <?= e((string) $calcul['portions']) ?> portions</p>
                            <p class="histoire-total-ligne histoire-portion">
                                <span class="histoire-total-libelle">Une portion</span>
                                <span class="histoire-total-valeur" data-compteur><?= e($valeur($calcul['par_portion'], 'kcal')) ?></span>
                            </p>
                            <p class="small text-body-secondary mb-0">Même calcul pour les protéines, les glucides, les lipides, les fibres et le sel. Seuls les arrondis d'affichage diffèrent.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>

<!-- ================= 3. Ce que fait l'application (grille « bento ») ================= -->
<section class="section-publique section-teintee" id="fonctionnalites" aria-labelledby="titreFonctions">
    <div class="container">
        <h2 class="titre-section" id="titreFonctions" data-reveler>Ce que fait l'application</h2>
        <p class="intro-section" data-reveler>Les vrais écrans de votre espace et de celui de votre nutritionniste, en miniature.</p>
        <div class="bento" data-reveler>
            <article class="bento-carte" style="--i: 0" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-journee" aria-hidden="true">
                    <div class="apercu-anneau-zone">
                        <svg class="apercu-anneau" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" pathLength="100" class="fond"/><circle cx="50" cy="50" r="40" pathLength="100" class="valeur"/></svg>
                        <span class="apercu-anneau-texte"><b class="apercu-compte"><span class="apercu-compte-pile"><span>3</span><span>4</span></span></b>/4</span>
                    </div>
                    <ul class="apercu-repas">
                        <li class="fait"><i class="bi bi-cup-hot"></i> Msemen et thé <span class="apercu-coche"><i class="bi bi-check-lg"></i></span></li>
                        <li class="fait"><i class="bi bi-sun"></i> Couscous <span class="apercu-coche"><i class="bi bi-check-lg"></i></span></li>
                        <li class="fait"><i class="bi bi-apple"></i> Lben et dattes <span class="apercu-coche"><i class="bi bi-check-lg"></i></span></li>
                        <li class="a-cocher"><i class="bi bi-moon-stars"></i> Chorba frik <span class="apercu-coche"><i class="bi bi-check-lg"></i></span></li>
                    </ul>
                </div>
                <h3 class="bento-titre">Ma journée, repas par repas</h3>
                <p class="bento-texte">Le patient voit ses repas du jour et coche ceux qu'il a pris, depuis son téléphone.</p>
            </article>

            <article class="bento-carte" style="--i: 1" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-allergie" aria-hidden="true">
                    <div class="apercu-champ"><span class="apercu-frappe">Arach</span><span class="apercu-curseur"></span><span class="apercu-etiquette"><i class="bi bi-exclamation-octagon-fill"></i> Arachides · allergie</span></div>
                </div>
                <h3 class="bento-titre">Allergies structurées</h3>
                <p class="bento-texte">Familles d'allergènes ou aliments précis, avec le niveau : allergie, intolérance, aversion.</p>
            </article>

            <article class="bento-carte" style="--i: 2" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-alerte" aria-hidden="true">
                    <div class="apercu-plat"><img src="<?= e(asset('img/plats/dattes-lben.svg')) ?>" alt="" width="34" height="34"><span>Dattes, lben et amandes</span></div>
                    <span class="apercu-badge-alerte"><i class="bi bi-exclamation-triangle-fill"></i> Contient : amande</span>
                </div>
                <h3 class="bento-titre">Alertes avant d'ajouter un plat</h3>
                <p class="bento-texte">Un plat contient un aliment exclu ? Le nutritionniste est averti tout de suite.</p>
            </article>

            <article class="bento-carte bento-large" style="--i: 3" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-grille" aria-hidden="true">
                    <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $j => $jour): ?>
                        <span class="apercu-jour"><?= e($jour) ?></span>
                    <?php endforeach; ?>
                    <?php for ($i = 0; $i < 28; $i++): ?>
                        <span class="apercu-case type-<?= e(['petit_dejeuner', 'dejeuner', 'collation', 'diner'][intdiv($i, 7)]) ?>" style="--i: <?= e((string) (($i % 7) * 4 + intdiv($i, 7))) ?>"></span>
                    <?php endfor; ?>
                </div>
                <h3 class="bento-titre">Programmes semaine par semaine</h3>
                <p class="bento-texte">Le nutritionniste remplit la grille, copie un jour ou une semaine, et voit les totaux comparés aux objectifs.</p>
            </article>

            <article class="bento-carte" style="--i: 4" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-barres" aria-hidden="true">
                    <?php foreach ([62, 78, 70, 88] as $i => $h): ?>
                        <span style="--h: <?= e((string) ($h / 100)) ?>; --i: <?= e((string) $i) ?>"></span>
                    <?php endforeach; ?>
                </div>
                <h3 class="bento-titre">Suivi de l'adhésion</h3>
                <p class="bento-texte">Taux par semaine, calendrier des repas et commentaires du patient.</p>
            </article>

            <article class="bento-carte" style="--i: 5" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-serie" aria-hidden="true">
                    <span class="flamme"><i class="bi bi-fire"></i></span>
                    <span class="apercu-serie-nombre"><span class="apercu-serie-chiffres"><span>1</span><span>2</span><span>3</span><span>4</span><span>5</span><span>6</span><span>7</span></span></span>
                    <span class="apercu-serie-unite">jours</span>
                </div>
                <h3 class="bento-titre">Une série qui encourage</h3>
                <p class="bento-texte">Jours complets d'affilée, sans jamais culpabiliser : une série interrompue repart simplement.</p>
            </article>

            <article class="bento-carte" style="--i: 6" data-lumiere data-anime-en-vue>
                <div class="bento-apercu apercu-demandes" aria-hidden="true">
                    <div class="apercu-demande nouvelle"><span class="point-nouveau"></span><b>Inscription</b> · à traiter</div>
                    <div class="apercu-demande"><b>Changer de nutritionniste</b> · prise en compte</div>
                    <div class="apercu-demande"><b>Signaler un problème</b> · traitée</div>
                </div>
                <h3 class="bento-titre">Demandes au responsable</h3>
                <p class="bento-texte">Inscriptions en ligne, changement de nutritionniste, questions : tout arrive au même endroit.</p>
            </article>
        </div>
    </div>
</section>

<!-- ================= 4. Bandeau défilant des plats analysés ================= -->
<?php if ($plats !== []): ?>
    <section class="section-plats" aria-labelledby="titrePlats">
        <div class="container">
            <h2 class="titre-section text-center" id="titrePlats" data-reveler><?= e((string) count($plats)) ?> plats analysés</h2>
            <p class="intro-section text-center" data-reveler>Énergie pour une portion de chaque recette de la bibliothèque.</p>
        </div>
        <?php $moitie = (int) ceil(count($plats) / 2); ?>
        <?php foreach ([array_slice($plats, 0, $moitie), array_slice($plats, $moitie)] as $numeroRangee => $rangee): ?>
            <div class="defilant<?= $numeroRangee === 1 ? ' defilant-inverse' : '' ?>">
                <?php // Deux copies de la liste : le défilement boucle sans saut. La 2e copie est cachée aux lecteurs d'écran. ?>
                <?php foreach ([false, true] as $copie): ?>
                    <ul class="defilant-piste list-unstyled"<?= $copie ? ' aria-hidden="true"' : '' ?>>
                        <?php foreach ($rangee as $p): ?>
                            <li class="plat-defilant">
                                <img src="<?= e(asset(IllustrationPlat::fichier($p['illustration']))) ?>" alt="" width="44" height="44" loading="lazy">
                                <span class="plat-defilant-nom"><?= e($p['nom']) ?></span>
                                <span class="plat-defilant-kcal"><?= e($valeur($p['valeurs']['energie'], 'kcal')) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<!-- ================= 5. L'application sur téléphone et ordinateur ================= -->
<section class="section-publique" id="ecrans" aria-labelledby="titreEcrans">
    <div class="container">
        <h2 class="titre-section" id="titreEcrans" data-reveler>Sur votre téléphone, sur son ordinateur</h2>
        <p class="intro-section" data-reveler>Vous renseignez vos repas dans votre espace ; votre nutritionniste prépare et suit votre programme dans le sien.</p>
        <div class="appareils" data-anime-en-vue>
            <div class="ordinateur" aria-hidden="true">
                <div class="ordinateur-ecran">
                    <div class="mini-menu"><span class="actif"></span><span></span><span></span><span></span><span></span></div>
                    <div class="mini-contenu">
                    <div class="mini-barre"><span></span><span></span><span></span></div>
                    <div class="mini-grille">
                        <?php for ($i = 0; $i < 28; $i++): ?>
                            <span class="type-<?= e(['petit_dejeuner', 'dejeuner', 'collation', 'diner'][$i % 4]) ?>" style="--i: <?= e((string) $i) ?>"></span>
                        <?php endfor; ?>
                    </div>
                    <div class="mini-totaux"><span style="--l: .92"></span><span style="--l: .78"></span><span style="--l: .86"></span></div>
                    </div>
                </div>
                <div class="ordinateur-socle"></div>
            </div>
            <div class="telephone" aria-hidden="true">
                <div class="telephone-ecran">
                    <div class="mini-entete">Bonjour, Yasmine</div>
                    <div class="mini-anneau"><svg viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" pathLength="100" class="fond"/><circle cx="50" cy="50" r="40" pathLength="100" class="valeur"/></svg><i class="bi bi-check-lg"></i></div>
                    <div class="mini-repas"><span class="type-petit_dejeuner"></span>Petit-déjeuner<i class="bi bi-check-circle-fill"></i></div>
                    <div class="mini-repas"><span class="type-dejeuner"></span>Déjeuner<i class="bi bi-check-circle-fill"></i></div>
                    <div class="mini-repas mini-repas-dernier"><span class="type-diner"></span>Dîner<i class="bi bi-check-circle-fill"></i></div>
                    <div class="mini-confettis"><i></i><i></i><i></i><i></i><i></i><i></i></div>
                </div>
            </div>
        </div>
        <p class="appareils-legende small text-body-secondary text-center mt-3 mb-0">
            Illustration : à gauche, la grille d'un programme sur l'ordinateur du nutritionniste ; à droite, la page « Aujourd'hui » du patient, dont les repas sont cochés au fil de la journée.
        </p>
    </div>
</section>

<!-- ================= Nos services ================= -->
<section class="section-publique section-teintee" id="services" aria-labelledby="titreServices">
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

<!-- ================= Comment ça marche (ligne qui relie les étapes) ================= -->
<section class="section-publique" id="fonctionnement" aria-labelledby="titreFonctionnement">
    <div class="container">
        <h2 class="titre-section" id="titreFonctionnement" data-reveler>Comment ça marche</h2>
        <p class="intro-section" data-reveler>Trois étapes, et vous voilà accompagné(e).</p>
        <div class="etapes-ligne" data-anime-en-vue>
            <span class="etapes-trait" aria-hidden="true"></span>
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
        </div>
    </div>
</section>

<!-- ================= Notre équipe (carte qui se retourne au survol ou au focus) ================= -->
<section class="section-publique section-teintee" id="equipe" aria-labelledby="titreEquipe">
    <div class="container">
        <h2 class="titre-section" id="titreEquipe" data-reveler>Notre équipe</h2>
        <p class="intro-section" data-reveler>Des nutritionnistes diplômés, à votre écoute.</p>
        <?php if ($equipe === []): ?>
            <p class="text-body-secondary">La présentation de l'équipe sera bientôt disponible.</p>
        <?php else: ?>
            <div class="row g-3" data-reveler>
                <?php foreach ($equipe as $rang => $membre): ?>
                    <div class="col-sm-6 col-lg-4" style="--i: <?= e((string) $rang) ?>">
                        <article class="carte-retournable" tabindex="0" aria-label="<?= e($membre->getNomComplet() . ', ' . $membre->getLibelleRole() . ', ' . ($membre->getSpecialite() ?? 'Nutrition générale')) ?>">
                            <div class="carte-retournable-interieur">
                                <div class="carte carte-membre carte-recto" aria-hidden="true">
                                    <span class="avatar avatar-grand"><?= e($membre->getInitiales()) ?></span>
                                    <div>
                                        <h3 class="h5 mb-1"><?= e($membre->getNomComplet()) ?></h3>
                                        <p class="mb-1 fw-semibold text-primary small"><?= e($membre->getLibelleRole()) ?></p>
                                        <p class="mb-0 text-body-secondary small"><?= e($membre->getSpecialite() ?? 'Nutrition générale') ?></p>
                                    </div>
                                </div>
                                <div class="carte carte-verso" aria-hidden="true">
                                    <p class="small text-uppercase fw-bold mb-1 carte-verso-titre">Spécialité</p>
                                    <p class="mb-2 fw-semibold"><?= e($membre->getSpecialite() ?? 'Nutrition générale') ?></p>
                                    <p class="small mb-0">Lors de l'inscription en ligne, vous pouvez indiquer <?= e($membre->getNomComplet()) ?> comme nutritionniste souhaité(e).</p>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ================= Questions fréquentes ================= -->
<section class="section-publique" id="questions" aria-labelledby="titreQuestions">
    <div class="container container-faq">
        <h2 class="titre-section" id="titreQuestions" data-reveler>Questions fréquentes</h2>
        <div class="accordion faq" id="faq" data-reveler>
            <?php foreach ($questions as $i => [$question, $reponse]): ?>
                <div class="accordion-item" style="--i: <?= e((string) $i) ?>">
                    <h3 class="accordion-header" id="faqTitre<?= e((string) $i) ?>">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqReponse<?= e((string) $i) ?>"
                                aria-expanded="false" aria-controls="faqReponse<?= e((string) $i) ?>"><?= e($question) ?></button>
                    </h3>
                    <div id="faqReponse<?= e((string) $i) ?>" class="accordion-collapse collapse" aria-labelledby="faqTitre<?= e((string) $i) ?>" data-bs-parent="#faq">
                        <div class="accordion-body"><?= e($reponse) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ================= Horaires et contact ================= -->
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
            <div class="col-md-6" style="--i: 1">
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

<!-- ================= Appel final ================= -->
<section class="appel-final" aria-labelledby="titreAppel">
    <div class="container">
        <div class="appel-final-carte" data-reveler>
            <div>
                <h2 class="appel-final-titre" id="titreAppel">Prêt(e) à manger mieux, sans renoncer à vos plats ?</h2>
                <p class="mb-0">Inscription en ligne en quelques minutes : un nutritionniste de la clinique vous recontacte.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e(url('inscription/formulaire')) ?>" class="btn btn-light btn-lg"><i class="bi bi-person-plus me-1" aria-hidden="true"></i> S'inscrire en ligne</a>
                <a href="<?= e(url('auth/connexion')) ?>" class="btn btn-outline-light btn-lg">Se connecter</a>
            </div>
        </div>
    </div>
</section>
