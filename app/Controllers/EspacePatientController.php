<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/**
 * Espace du patient (pensé pour le téléphone).
 * En phase 1, seule la page « Aujourd'hui » existe, avec un état vide :
 * les programmes alimentaires arrivent en phase 5 et le suivi en phase 6.
 */
final class EspacePatientController extends Controller
{
    /** Page d'accueil du patient : ses repas du jour. */
    public function aujourdhui(): void
    {
        $this->render('patient/aujourdhui', [
            'titre' => "Aujourd'hui",
            'aujourdhui' => new \DateTimeImmutable('today'),
        ]);
    }
}
