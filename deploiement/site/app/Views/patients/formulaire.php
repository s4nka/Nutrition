<?php
/**
 * Formulaire de création ou de modification d'un dossier patient.
 * Variables : $patient (null = création), $valeurs, $erreurs, $nutritionnistes (chef, création : choix du référent),
 * $etiquettes (phase 8D : allergies et exclusions déjà choisies, saisie par étiquettes).
 */
use App\Core\Csrf;
use App\Models\Patient;

$creation = $patient === null;
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Patients', 'patients/liste']];
if (!$creation) {
    $filAriane[] = [$patient->getNomComplet(), 'patients/voir', ['id' => $patient->getId()]];
}
$filAriane[] = [$creation ? 'Nouveau patient' : 'Modifier', null];
$scripts = ['js/patient-form.js', 'js/saisie-etiquettes.js'];

$action = $creation ? url('patients/enregistrer') : url('patients/mettre-a-jour', ['id' => $patient->getId()]);
$annuler = $creation ? url('patients/liste') : url('patients/voir', ['id' => $patient->getId()]);
$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');

/** Liste déroulante à partir d'une constante (valeur => libellé), avec un choix vide facultatif. */
$liste = function (string $champ, array $options, string $vide) use ($valeur, $erreurs): void { ?>
    <select class="<?= classeChamp($erreurs, $champ, 'form-select') ?>" id="<?= e($champ) ?>" name="<?= e($champ) ?>" <?= decritErreur($erreurs, $champ) ?>>
        <option value=""><?= e($vide) ?></option>
        <?php foreach ($options as $code => $libelle): ?>
            <option value="<?= e($code) ?>" <?= $code === $valeur($champ) ? 'selected' : '' ?>><?= e($libelle) ?></option>
        <?php endforeach; ?>
    </select>
    <?= erreurChamp($erreurs, $champ) ?>
<?php };
?>
<h1 class="titre-page"><?= e($titre) ?></h1>

<?php if ($erreurs !== []): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
        Le dossier n'a pas été enregistré : corrigez les champs signalés en rouge.
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" novalidate>
    <?= Csrf::champ() ?>
    <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>

    <section class="carte mb-4">
        <h2 class="h5 mb-3">Informations personnelles</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="prenom" class="form-label">Prénom <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="text" class="<?= classeChamp($erreurs, 'prenom') ?>" id="prenom" name="prenom" value="<?= e($valeur('prenom')) ?>"
                       placeholder="Ex. : Yasmine" maxlength="100" required <?= decritErreur($erreurs, 'prenom') ?>>
                <?= erreurChamp($erreurs, 'prenom') ?>
            </div>
            <div class="col-md-6">
                <label for="nom" class="form-label">Nom <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                       placeholder="Ex. : Boudiaf" maxlength="100" required <?= decritErreur($erreurs, 'nom') ?>>
                <?= erreurChamp($erreurs, 'nom') ?>
            </div>
            <div class="col-sm-6 col-md-4">
                <label for="sexe" class="form-label">Sexe <span class="obligatoire" aria-hidden="true">*</span></label>
                <?php $liste('sexe', Patient::SEXES, 'Choisir…'); ?>
            </div>
            <div class="col-sm-6 col-md-4">
                <label for="date_naissance" class="form-label">Date de naissance <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="date" class="<?= classeChamp($erreurs, 'date_naissance') ?>" id="date_naissance" name="date_naissance"
                       value="<?= e($valeur('date_naissance')) ?>" max="<?= e(date('Y-m-d')) ?>" required <?= decritErreur($erreurs, 'date_naissance') ?>>
                <?= erreurChamp($erreurs, 'date_naissance') ?>
            </div>
            <div class="col-md-4">
                <label for="telephone" class="form-label">Téléphone</label>
                <input type="tel" class="<?= classeChamp($erreurs, 'telephone') ?>" id="telephone" name="telephone" value="<?= e($valeur('telephone')) ?>"
                       placeholder="Ex. : 0550 12 34 56 ou +213 550 12 34 56" maxlength="20" <?= decritErreur($erreurs, 'telephone') ?>>
                <?= erreurChamp($erreurs, 'telephone') ?>
            </div>
        </div>
    </section>

    <section class="carte mb-4">
        <h2 class="h5 mb-3">Santé et nutrition</h2>
        <div class="row g-3">
            <div class="col-sm-6 col-md-3">
                <label for="taille_cm" class="form-label">Taille</label>
                <div class="input-group has-validation">
                    <input type="text" inputmode="decimal" class="<?= classeChamp($erreurs, 'taille_cm') ?>" id="taille_cm" name="taille_cm"
                           value="<?= e($valeur('taille_cm')) ?>" placeholder="Ex. : 165" <?= decritErreur($erreurs, 'taille_cm') ?>>
                    <span class="input-group-text">cm</span>
                    <?= erreurChamp($erreurs, 'taille_cm') ?>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="poids_kg" class="form-label">Poids</label>
                <div class="input-group has-validation">
                    <input type="text" inputmode="decimal" class="<?= classeChamp($erreurs, 'poids_kg') ?>" id="poids_kg" name="poids_kg"
                           value="<?= e($valeur('poids_kg')) ?>" placeholder="Ex. : 68,5" <?= decritErreur($erreurs, 'poids_kg') ?>>
                    <span class="input-group-text">kg</span>
                    <?= erreurChamp($erreurs, 'poids_kg') ?>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="niveau_activite" class="form-label">Niveau d'activité</label>
                <?php $liste('niveau_activite', Patient::NIVEAUX_ACTIVITE, 'Non renseigné'); ?>
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="objectif" class="form-label">Objectif</label>
                <?php $liste('objectif', Patient::OBJECTIFS, 'Non renseigné'); ?>
            </div>
            <div class="col-12">
                <?php
                $idChamp = 'saisie-exclusions';
                $libelle = 'Allergies, intolérances et aliments à éviter';
                $aide = null;
                $erreurEtiquettes = $erreurs['exclusions'] ?? null;
                require RACINE . '/app/Views/partials/saisie_etiquettes.php';
                ?>
            </div>
            <div class="col-md-6">
                <label for="allergies" class="form-label">Autres précisions (texte libre)</label>
                <textarea class="<?= classeChamp($erreurs, 'allergies') ?>" id="allergies" name="allergies" rows="3" maxlength="2000"
                          placeholder="Ce que les étiquettes ne disent pas : traces, situations à risque…" <?= decritErreur($erreurs, 'allergies') ?>><?= e($valeur('allergies')) ?></textarea>
                <?= erreurChamp($erreurs, 'allergies') ?>
            </div>
            <div class="col-md-6">
                <label for="notes" class="form-label">Notes du nutritionniste</label>
                <textarea class="<?= classeChamp($erreurs, 'notes') ?>" id="notes" name="notes" rows="3" maxlength="5000"
                          placeholder="Antécédents, habitudes alimentaires, traitement…" <?= decritErreur($erreurs, 'notes') ?>><?= e($valeur('notes')) ?></textarea>
                <?= erreurChamp($erreurs, 'notes') ?>
            </div>
        </div>
    </section>

    <section class="carte mb-4">
        <h2 class="h5 mb-3">Connexion à l'espace patient</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="email" class="form-label">Adresse e-mail <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="email" class="<?= classeChamp($erreurs, 'email') ?>" id="email" name="email" value="<?= e($valeur('email')) ?>"
                       placeholder="prenom.nom@exemple.dz" maxlength="190" required autocomplete="off" <?= decritErreur($erreurs, 'email') ?>>
                <div class="form-text">C'est l'identifiant de connexion du patient.</div>
                <?= erreurChamp($erreurs, 'email') ?>
            </div>
            <?php if ($creation): ?>
                <div class="col-md-6">
                    <label for="mot_de_passe" class="form-label">Mot de passe provisoire <span class="obligatoire" aria-hidden="true">*</span></label>
                    <div class="input-group has-validation">
                        <input type="text" class="<?= classeChamp($erreurs, 'mot_de_passe') ?> police-mono" id="mot_de_passe" name="mot_de_passe"
                               autocomplete="off" minlength="8" required aria-describedby="aideMotDePasse" spellcheck="false">
                        <button type="button" class="btn btn-outline-primary" id="genererMotDePasse" data-url="<?= e(url('patients/mot-de-passe-json')) ?>">
                            <i class="bi bi-magic me-1" aria-hidden="true"></i> Générer
                        </button>
                        <?= erreurChamp($erreurs, 'mot_de_passe') ?>
                    </div>
                    <div id="aideMotDePasse" class="form-text">Au moins 8 caractères, dont une lettre et un chiffre. Il sera affiché une seule fois après l'enregistrement.</div>
                </div>
                <?php if ($nutritionnistes !== []): ?>
                    <div class="col-md-6">
                        <label for="referent_id" class="form-label">Nutritionniste référent <span class="obligatoire" aria-hidden="true">*</span></label>
                        <select class="<?= classeChamp($erreurs, 'referent_id', 'form-select') ?>" id="referent_id" name="referent_id" required>
                            <?php foreach ($nutritionnistes as $n): ?>
                                <option value="<?= e((string) $n->getId()) ?>" <?= (string) $n->getId() === $valeur('referent_id') ? 'selected' : '' ?>><?= e($n->getNomComplet()) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= erreurChamp($erreurs, 'referent_id') ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e($annuler) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer</button>
    </div>
</form>
