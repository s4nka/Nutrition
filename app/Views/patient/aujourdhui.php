<?php
/**
 * Espace patient — « Aujourd'hui ».
 * Phase 1 : état vide (les programmes arrivent en phase 5, l'affichage des repas en phase 6).
 * Variables : $utilisateurConnecte, $aujourdhui (DateTimeImmutable).
 */
use App\Core\Format;
?>
<p class="text-body-secondary mb-1"><?= e(Format::majuscule(Format::dateLongue($aujourdhui))) ?></p>
<h1 class="titre-page">Bonjour, <?= e($utilisateurConnecte->getPrenom()) ?></h1>

<div class="etat-vide carte">
    <i class="bi bi-calendar2-heart etat-vide-icone" aria-hidden="true"></i>
    <h2 class="h5">Aucun programme pour l'instant</h2>
    <p class="mb-0 text-body-secondary">Votre nutritionniste ne vous a pas encore attribué de programme.</p>
</div>
