<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\PatientExclusion;

/**
 * Suggestions de la saisie des allergies par étiquettes (phase 8D,
 * assets/js/saisie-etiquettes.js) : familles d'allergènes d'abord, puis aliments.
 *
 * Accès : tout utilisateur connecté (équipe et patients), et le visiteur qui a ouvert
 * le formulaire d'inscription dans cette session (sinon 401). La réponse ne contient que
 * l'identifiant, le type, le nom et le badge : aucune valeur nutritionnelle, aucune donnée
 * de patient (ce ne sont que des noms d'aliments et de familles, communs à toute la clinique).
 */
final class ExclusionController extends Controller
{
    /** GET exclusions/suggestions-json?q=arach&exclus[]=allergene-3 */
    public function suggestionsJson(): void
    {
        $visiteurInscription = isset($_SESSION[InscriptionController::CLE_AFFICHAGE]);
        if (!Auth::estConnecte() && !$visiteurInscription) {
            $this->json(['erreur' => 'Votre session a expiré. Rechargez la page.'], 401);
        }
        $exclus = $_GET['exclus'] ?? [];
        $exclus = is_array($exclus) ? array_slice(array_filter($exclus, 'is_string'), 0, PatientExclusion::MAXIMUM) : [];

        $texte = is_string($_GET['q'] ?? null) ? mb_substr($_GET['q'], 0, 100) : '';
        $this->json(['suggestions' => PatientExclusion::suggestions($texte, $exclus)]);
    }
}
