<?php
/**
 * Formulaire public « S'inscrire » (phase 8B, RG21 à RG23).
 * Variables : $valeurs (saisie à réafficher, sans les mots de passe), $erreurs (champ => message ;
 *             « general » = refus anti-abus), $nutritionnistes (Nutritionniste[] actifs, chef compris),
 *             $etiquettes (phase 8D : allergies déjà choisies, réaffichées après une erreur).
 * Le champ « site_web » est le piège à robots (RG23) : caché aux personnes, il doit rester vide.
 */
use App\Core\Csrf;
use App\Models\Demande;
use App\Models\Inscription;
use App\Models\Patient;

$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');
$scripts = ['js/saisie-etiquettes.js'];
$dateMax = (new DateTimeImmutable('today'))->modify('-' . Inscription::AGE_MINIMUM . ' years')->format('Y-m-d');
?>
<section class="section-publique pt-3">
    <div class="container container-formulaire">
        <h1 class="titre-page mb-1">Inscription en ligne</h1>
        <p class="text-body-secondary mb-4">
            Créez votre compte patient. Le responsable de la clinique vous attribuera ensuite un nutritionniste,
            qui vous contactera pour votre première consultation.
        </p>

        <?php if (isset($erreurs['general'])): ?>
            <div class="alert alert-danger d-flex gap-2" role="alert">
                <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                <div><?= e($erreurs['general']) ?></div>
            </div>
        <?php elseif ($erreurs !== []): ?>
            <div class="alert alert-danger" role="alert">
                <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
                Votre inscription n'a pas été enregistrée : corrigez les champs signalés en rouge.
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('inscription/enregistrer')) ?>" novalidate>
            <?= Csrf::champ() ?>
            <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>

            <!-- RG23 : champ piège, invisible pour les personnes (ne pas remplir). -->
            <div class="champ-piege" aria-hidden="true">
                <label for="<?= e(Inscription::CHAMP_PIEGE) ?>">Ne pas remplir ce champ</label>
                <input type="text" id="<?= e(Inscription::CHAMP_PIEGE) ?>" name="<?= e(Inscription::CHAMP_PIEGE) ?>" value="" tabindex="-1" autocomplete="off">
            </div>

            <section class="carte mb-4">
                <h2 class="h5 mb-3">Vous</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="prenom" class="form-label">Prénom <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="text" class="<?= classeChamp($erreurs, 'prenom') ?>" id="prenom" name="prenom" value="<?= e($valeur('prenom')) ?>"
                               placeholder="Ex. : Nadia" maxlength="100" autocomplete="given-name" required <?= decritErreur($erreurs, 'prenom') ?>>
                        <?= erreurChamp($erreurs, 'prenom') ?>
                    </div>
                    <div class="col-md-6">
                        <label for="nom" class="form-label">Nom <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                               placeholder="Ex. : Saadi" maxlength="100" autocomplete="family-name" required <?= decritErreur($erreurs, 'nom') ?>>
                        <?= erreurChamp($erreurs, 'nom') ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="sexe" class="form-label">Sexe <span class="obligatoire" aria-hidden="true">*</span></label>
                        <select class="<?= classeChamp($erreurs, 'sexe', 'form-select') ?>" id="sexe" name="sexe" required <?= decritErreur($erreurs, 'sexe') ?>>
                            <option value="">Choisissez…</option>
                            <?php foreach (Patient::SEXES as $code => $libelle): ?>
                                <option value="<?= e($code) ?>" <?= $code === $valeur('sexe') ? 'selected' : '' ?>><?= e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= erreurChamp($erreurs, 'sexe') ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="date_naissance" class="form-label">Date de naissance <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="date" class="<?= classeChamp($erreurs, 'date_naissance') ?>" id="date_naissance" name="date_naissance"
                               value="<?= e($valeur('date_naissance')) ?>" max="<?= e($dateMax) ?>" autocomplete="bday" required
                               aria-describedby="aideNaissance<?= isset($erreurs['date_naissance']) ? ' erreur-date_naissance' : '' ?>">
                        <div id="aideNaissance" class="form-text">L'inscription en ligne est réservée aux personnes de 18 ans et plus.</div>
                        <?= erreurChamp($erreurs, 'date_naissance') ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="telephone" class="form-label">Téléphone <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="tel" class="<?= classeChamp($erreurs, 'telephone') ?>" id="telephone" name="telephone" value="<?= e($valeur('telephone')) ?>"
                               placeholder="Ex. : 0550 12 34 56" maxlength="20" autocomplete="tel" required
                               aria-describedby="aideTelephone<?= isset($erreurs['telephone']) ? ' erreur-telephone' : '' ?>">
                        <div id="aideTelephone" class="form-text">Votre nutritionniste vous appellera à ce numéro.</div>
                        <?= erreurChamp($erreurs, 'telephone') ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="email" class="form-label">Adresse e-mail <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="email" class="<?= classeChamp($erreurs, 'email') ?>" id="email" name="email" value="<?= e($valeur('email')) ?>"
                               placeholder="prenom.nom@exemple.dz" maxlength="190" autocomplete="email" required
                               aria-describedby="aideEmail<?= isset($erreurs['email']) ? ' erreur-email' : '' ?>">
                        <div id="aideEmail" class="form-text">C'est votre identifiant de connexion.</div>
                        <?= erreurChamp($erreurs, 'email') ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="mot_de_passe" class="form-label">Mot de passe <span class="obligatoire" aria-hidden="true">*</span></label>
                        <div class="input-group has-validation">
                            <input type="password" class="<?= classeChamp($erreurs, 'mot_de_passe') ?>" id="mot_de_passe" name="mot_de_passe"
                                   autocomplete="new-password" required aria-describedby="aideMotDePasse<?= isset($erreurs['mot_de_passe']) ? ' erreur-mot_de_passe' : '' ?>">
                            <button type="button" class="btn btn-outline-secondary" data-afficher-mot-de-passe="mot_de_passe"
                                    aria-label="Afficher le mot de passe" title="Afficher le mot de passe">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                            <?= erreurChamp($erreurs, 'mot_de_passe') ?>
                        </div>
                        <div id="aideMotDePasse" class="form-text">Au moins 8 caractères, dont une lettre et un chiffre.</div>
                    </div>
                    <div class="col-sm-6">
                        <label for="mot_de_passe_confirmation" class="form-label">Confirmation du mot de passe <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="password" class="<?= classeChamp($erreurs, 'mot_de_passe_confirmation') ?>" id="mot_de_passe_confirmation"
                               name="mot_de_passe_confirmation" autocomplete="new-password" required <?= decritErreur($erreurs, 'mot_de_passe_confirmation') ?>>
                        <?= erreurChamp($erreurs, 'mot_de_passe_confirmation') ?>
                    </div>
                </div>
            </section>

            <section class="carte mb-4">
                <h2 class="h5 mb-3">Votre suivi</h2>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="nutritionniste_souhaite_id" class="form-label">Nutritionniste souhaité <span class="small text-body-secondary">(facultatif)</span></label>
                        <select class="<?= classeChamp($erreurs, 'nutritionniste_souhaite_id', 'form-select') ?>" id="nutritionniste_souhaite_id"
                                name="nutritionniste_souhaite_id" aria-describedby="aideSouhait<?= isset($erreurs['nutritionniste_souhaite_id']) ? ' erreur-nutritionniste_souhaite_id' : '' ?>">
                            <option value="">Sans préférence</option>
                            <?php foreach ($nutritionnistes as $n): ?>
                                <option value="<?= e((string) $n->getId()) ?>" <?= (string) $n->getId() === $valeur('nutritionniste_souhaite_id') ? 'selected' : '' ?>>
                                    <?= e($n->getNomComplet()) ?><?= $n->getSpecialite() !== null ? ' — ' . e($n->getSpecialite()) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="aideSouhait" class="form-text">Le responsable de la clinique en tiendra compte, selon les disponibilités.</div>
                        <?= erreurChamp($erreurs, 'nutritionniste_souhaite_id') ?>
                    </div>
                    <div class="col-12">
                        <label for="motif" class="form-label">Motif de consultation <span class="small text-body-secondary">(facultatif)</span></label>
                        <textarea class="<?= classeChamp($erreurs, 'motif') ?>" id="motif" name="motif" rows="4" maxlength="<?= e((string) Demande::MOTIF_INSCRIPTION_LONGUEUR_MAX) ?>"
                                  placeholder="Par exemple : perdre du poids, mieux équilibrer mes repas, diabète…" <?= decritErreur($erreurs, 'motif') ?>><?= e($valeur('motif')) ?></textarea>
                        <?= erreurChamp($erreurs, 'motif') ?>
                    </div>
                </div>
            </section>

            <?php // Phase 8D : section facultative, enregistrée dans la même transaction que le compte. ?>
            <section class="carte mb-4">
                <h2 class="h5 mb-1">Allergies ou intolérances connues <span class="small text-body-secondary fw-normal">(facultatif)</span></h2>
                <p class="small text-body-secondary">Votre nutritionniste les vérifiera avec vous lors de la première consultation.</p>
                <?php
                $idChamp = 'saisie-exclusions-inscription';
                $libelle = 'Allergies, intolérances ou aliments que vous ne mangez pas';
                $aide = 'Tapez au moins 2 lettres (par exemple « arachide » ou « lait »), puis choisissez dans la liste.';
                $erreurEtiquettes = $erreurs['exclusions'] ?? null;
                require RACINE . '/app/Views/partials/saisie_etiquettes.php';
                ?>
                <div class="mt-3">
                    <label for="allergies" class="form-label">Autres précisions <span class="small text-body-secondary">(facultatif)</span></label>
                    <textarea class="<?= classeChamp($erreurs, 'allergies') ?>" id="allergies" name="allergies" rows="2" maxlength="2000"
                              placeholder="Par exemple : réaction forte même à l'odeur" <?= decritErreur($erreurs, 'allergies') ?>><?= e($valeur('allergies')) ?></textarea>
                    <?= erreurChamp($erreurs, 'allergies') ?>
                </div>
            </section>

            <section class="carte mb-4">
                <div class="form-check">
                    <input class="<?= isset($erreurs['consentement']) ? 'form-check-input is-invalid' : 'form-check-input' ?>" type="checkbox" value="1"
                           id="consentement" name="consentement" required <?= $valeur('consentement') === '1' ? 'checked' : '' ?> <?= decritErreur($erreurs, 'consentement') ?>>
                    <label class="form-check-label" for="consentement">
                        <?= e(Inscription::TEXTE_CONSENTEMENT) ?> <span class="obligatoire" aria-hidden="true">*</span>
                    </label>
                    <?= erreurChamp($erreurs, 'consentement') ?>
                </div>
            </section>

            <div class="d-flex flex-wrap gap-2 justify-content-end">
                <a href="<?= e(url('accueil/index')) ?>" class="btn btn-outline-secondary">Annuler</a>
                <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Créer mon compte</button>
            </div>
            <p class="small text-body-secondary mt-3 mb-0 text-end">
                Déjà inscrit(e) ? <a href="<?= e(url('auth/connexion')) ?>">Se connecter</a>
            </p>
        </form>
    </div>
</section>
