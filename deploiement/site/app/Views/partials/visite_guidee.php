<?php
/**
 * Visite guidée de l'espace patient (phase 8F), montrée une seule fois, sur « Aujourd'hui ».
 * Données lues par assets/js/visite-guidee.js : étapes (élément à mettre en valeur : sélecteurs CSS
 * séparés par « | », le premier trouvé sur la page est pris ; titre, texte),
 * adresse et jeton CSRF pour noter « visite vue ». Sans JavaScript, rien ne s'affiche.
 * Les textes sont écrits ici (échappés) ; le JavaScript les place avec textContent.
 */
use App\Core\Csrf;

$etapesVisite = [
    ['.navigation-patient a[href*="patient/aujourdhui"]', 'Aujourd\'hui', 'Chaque jour, vos repas apparaissent ici, dans l\'ordre de la journée, avec ce qu\'ils apportent.'],
    ['.boutons-suivi|.carte-journee', 'Renseignez vos repas', 'Après un repas, touchez « Réalisé », « Partiellement » ou « Non réalisé ». Vous pouvez ajouter un commentaire pour votre nutritionniste.'],
    ['.navigation-patient a[href*="patient/programme"]', 'Mon programme', 'Toute la semaine, jour par jour. Touchez un plat pour voir ses ingrédients ajustés à votre portion et sa préparation.'],
    ['.navigation-patient a[href*="patient/demandes"]', 'Demandes', 'Une question, un souci, l\'envie de changer de nutritionniste ? Écrivez au responsable de la clinique.'],
];
?>
<div id="visiteGuidee" hidden
     data-url="<?= e(url('compte/tour-vu-json')) ?>"
     data-jeton="<?= e(Csrf::jeton()) ?>">
    <?php foreach ($etapesVisite as [$cible, $titreEtape, $texteEtape]): ?>
        <div data-etape-visite data-cible="<?= e($cible) ?>" data-titre="<?= e($titreEtape) ?>" data-texte="<?= e($texteEtape) ?>"></div>
    <?php endforeach; ?>
</div>
