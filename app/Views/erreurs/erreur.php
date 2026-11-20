<?php
/**
 * Page d'erreur 403 / 404 / 405, affichée dans le gabarit de l'utilisateur.
 * Variables : $code, $titre, $message (facultatif), $utilisateurConnecte (ou null).
 */
use App\Core\Auth;

$messages = [
    403 => "Vous n'avez pas les droits nécessaires pour accéder à cette page.",
    404 => "La page demandée n'existe pas ou a été déplacée.",
    405 => "Cette action ne peut pas être appelée de cette façon.",
];
$icones = [403 => 'shield-lock', 404 => 'signpost-split', 405 => 'slash-circle'];
?>
<div class="etat-vide <?= $utilisateurConnecte !== null ? 'carte' : '' ?>">
    <i class="bi bi-<?= e($icones[$code] ?? 'exclamation-circle') ?> etat-vide-icone" aria-hidden="true"></i>
    <p class="code-erreur mb-1">Erreur <?= e((string) $code) ?></p>
    <h1 class="h4"><?= e($titre) ?></h1>
    <p class="text-body-secondary"><?= e($message ?? ($messages[$code] ?? 'Une erreur est survenue.')) ?></p>
    <a href="<?= e(url(Auth::routeAccueil())) ?>" class="btn btn-primary">
        <i class="bi bi-house me-1" aria-hidden="true"></i>
        <?= $utilisateurConnecte !== null ? "Retour à l'accueil" : 'Aller à la page de connexion' ?>
    </a>
</div>
