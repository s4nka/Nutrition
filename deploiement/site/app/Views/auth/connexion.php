<?php
/**
 * Formulaire de connexion.
 * Variables : $email (valeur saisie), $erreur (message générique ou null).
 */
use App\Core\Csrf;
?>
<?php if ($erreur !== null): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <div><?= e($erreur) ?></div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('auth/connexion')) ?>" novalidate>
    <?= Csrf::champ() ?>
    <?php // Phase 8E : étiquettes flottantes (l'étiquette remonte en douceur quand le champ est rempli). ?>
    <div class="input-group mb-3">
        <span class="input-group-text"><i class="bi bi-envelope" aria-hidden="true"></i></span>
        <div class="form-floating">
            <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>"
                   placeholder="prenom.nom@exemple.dz" autocomplete="username" required autofocus>
            <label for="email">Adresse e-mail <span class="obligatoire" aria-hidden="true">*</span></label>
        </div>
    </div>
    <div class="input-group mb-4">
        <span class="input-group-text"><i class="bi bi-lock" aria-hidden="true"></i></span>
        <div class="form-floating">
            <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe"
                   placeholder="Votre mot de passe" autocomplete="current-password" required>
            <label for="mot_de_passe">Mot de passe <span class="obligatoire" aria-hidden="true">*</span></label>
        </div>
        <button type="button" class="btn btn-outline-secondary" data-afficher-mot-de-passe="mot_de_passe"
                aria-label="Afficher le mot de passe" title="Afficher le mot de passe">
            <i class="bi bi-eye" aria-hidden="true"></i>
        </button>
    </div>
    <button type="submit" class="btn btn-primary w-100 btn-lg">
        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i> Se connecter
    </button>
</form>
<p class="text-center mt-4 mb-2">
    Pas encore de compte ? <a href="<?= e(url('inscription/formulaire')) ?>" class="fw-semibold">S'inscrire</a>
</p>
<p class="small text-body-secondary text-center mb-2">
    Mot de passe oublié ? Adressez-vous à votre nutritionniste ou au responsable de la clinique.
</p>
<p class="small text-center mb-0">
    <a href="<?= e(url('accueil/index')) ?>"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Retour à l'accueil</a>
</p>
