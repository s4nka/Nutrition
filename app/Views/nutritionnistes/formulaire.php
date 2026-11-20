<?php
/**
 * Formulaire de création ou de modification d'un nutritionniste (chef).
 * Variables : $nutritionniste (null = création), $valeurs (champ => valeur saisie), $erreurs (champ => message).
 */
use App\Core\Csrf;

$creation = $nutritionniste === null;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Nutritionnistes', 'nutritionnistes/liste'],
];
if (!$creation) {
    $filAriane[] = [$nutritionniste->getNomComplet(), 'nutritionnistes/voir', ['id' => $nutritionniste->getId()]];
}
$filAriane[] = [$creation ? 'Nouveau' : 'Modifier', null];

$action = $creation
    ? url('nutritionnistes/enregistrer')
    : url('nutritionnistes/mettre-a-jour', ['id' => $nutritionniste->getId()]);
$annuler = $creation
    ? url('nutritionnistes/liste')
    : url('nutritionnistes/voir', ['id' => $nutritionniste->getId()]);

$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');
$classe = fn (string $champ, string $base = 'form-control'): string => $base . (isset($erreurs[$champ]) ? ' is-invalid' : '');
$erreur = fn (string $champ): string => isset($erreurs[$champ])
    ? '<div class="invalid-feedback" id="erreur-' . e($champ) . '">' . e($erreurs[$champ]) . '</div>' : '';
$decrit = fn (string $champ): string => isset($erreurs[$champ]) ? 'aria-describedby="erreur-' . e($champ) . '"' : '';
?>
<h1 class="titre-page"><?= e($titre) ?></h1>

<?php if ($erreurs !== []): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
        Le formulaire contient des erreurs. Corrigez les champs signalés en rouge.
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="carte" novalidate>
    <?= Csrf::champ() ?>
    <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>

    <h2 class="h6 text-uppercase text-body-secondary mb-3">Identité</h2>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label for="prenom" class="form-label">Prénom <span class="obligatoire" aria-hidden="true">*</span></label>
            <input type="text" class="<?= $classe('prenom') ?>" id="prenom" name="prenom" value="<?= e($valeur('prenom')) ?>"
                   placeholder="Ex. : Karim" maxlength="100" required <?= $decrit('prenom') ?>>
            <?= $erreur('prenom') ?>
        </div>
        <div class="col-md-6">
            <label for="nom" class="form-label">Nom <span class="obligatoire" aria-hidden="true">*</span></label>
            <input type="text" class="<?= $classe('nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                   placeholder="Ex. : Haddad" maxlength="100" required <?= $decrit('nom') ?>>
            <?= $erreur('nom') ?>
        </div>
        <div class="col-md-6">
            <label for="telephone" class="form-label">Téléphone</label>
            <input type="tel" class="<?= $classe('telephone') ?>" id="telephone" name="telephone" value="<?= e($valeur('telephone')) ?>"
                   placeholder="Ex. : 0550 12 34 56" maxlength="20" <?= $decrit('telephone') ?>>
            <?= $erreur('telephone') ?>
        </div>
        <div class="col-md-6">
            <label for="specialite" class="form-label">Spécialité</label>
            <input type="text" class="<?= $classe('specialite') ?>" id="specialite" name="specialite" value="<?= e($valeur('specialite')) ?>"
                   placeholder="Ex. : Nutrition sportive" maxlength="150" <?= $decrit('specialite') ?>>
            <?= $erreur('specialite') ?>
        </div>
    </div>

    <h2 class="h6 text-uppercase text-body-secondary mb-3">Connexion</h2>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label for="email" class="form-label">Adresse e-mail <span class="obligatoire" aria-hidden="true">*</span></label>
            <input type="email" class="<?= $classe('email') ?>" id="email" name="email" value="<?= e($valeur('email')) ?>"
                   placeholder="prenom.nom@exemple.dz" maxlength="190" required autocomplete="off" <?= $decrit('email') ?>>
            <div class="form-text">C'est l'identifiant de connexion.</div>
            <?= $erreur('email') ?>
        </div>
        <?php if ($creation): ?>
            <div class="col-md-6"></div>
            <div class="col-md-6">
                <label for="mot_de_passe" class="form-label">Mot de passe provisoire <span class="obligatoire" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                    <input type="password" class="<?= $classe('mot_de_passe') ?>" id="mot_de_passe" name="mot_de_passe"
                           autocomplete="new-password" required minlength="8" <?= $decrit('mot_de_passe') ?>>
                    <button type="button" class="btn btn-outline-secondary" data-afficher-mot-de-passe="mot_de_passe"
                            aria-label="Afficher le mot de passe" title="Afficher le mot de passe">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                    <?= $erreur('mot_de_passe') ?>
                </div>
                <div class="form-text">Au moins 8 caractères, dont une lettre et un chiffre. La personne pourra le changer dans « Mon compte ».</div>
            </div>
            <div class="col-md-6">
                <label for="confirmation" class="form-label">Confirmation <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="password" class="<?= $classe('confirmation') ?>" id="confirmation" name="confirmation"
                       autocomplete="new-password" required <?= $decrit('confirmation') ?>>
                <?= $erreur('confirmation') ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e($annuler) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer
        </button>
    </div>
</form>
