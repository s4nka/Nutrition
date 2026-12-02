<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Models\Inscription;
use App\Models\Nutritionniste;

/**
 * Inscription en ligne d'un nouveau patient (phase 8B, RG21 à RG23).
 *
 * Les vérifications sont dans le modèle Inscription ; le contrôleur lit le formulaire,
 * mémorise l'heure d'affichage (RG23 : envoi trop rapide), puis connecte le nouveau
 * patient et l'envoie vers sa page d'attente.
 * Les deux actions sont publiques ; un utilisateur déjà connecté est renvoyé vers son espace.
 */
final class InscriptionController extends Controller
{
    /**
     * Clé de session : heure (horodatage) du dernier affichage du formulaire.
     * Publique : les suggestions d'allergies (ExclusionController) ne répondent à un visiteur
     * que s'il a ouvert ce formulaire.
     */
    public const CLE_AFFICHAGE = 'inscription_affichee_a';

    /** Formulaire « S'inscrire ». */
    public function formulaire(): void
    {
        $this->redirigerSiConnecte();
        $this->afficherFormulaire([
            'nom' => '', 'prenom' => '', 'sexe' => '', 'date_naissance' => '', 'telephone' => '', 'email' => '',
            // Le souhait peut être présélectionné depuis la carte d'un nutritionniste de la page d'accueil.
            'nutritionniste_souhaite_id' => ctype_digit((string) ($_GET['nutritionniste'] ?? '')) ? (string) $_GET['nutritionniste'] : '',
            'motif' => '', 'consentement' => '', 'allergies' => '',
        ], [], []);
    }

    /** Enregistre l'inscription (POST), connecte le patient et affiche sa page d'attente. */
    public function enregistrer(): void
    {
        $this->redirigerSiConnecte();
        $this->requirePost();

        $inscription = new Inscription($_POST);
        $afficheeA = isset($_SESSION[self::CLE_AFFICHAGE]) ? (int) $_SESSION[self::CLE_AFFICHAGE] : null;
        $adresseIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $erreurs = $inscription->valider($afficheeA, $adresseIp);
        if ($erreurs === []) {
            try {
                $patient = $inscription->enregistrer($adresseIp);
                unset($_SESSION[self::CLE_AFFICHAGE]);
                Auth::connecter($patient);
                Flash::succes('Bienvenue, ' . $patient->getPrenom() . ' ! Votre compte est créé.');
                $this->redirect('patient/bienvenue');
            } catch (\DomainException $e) {
                // La transaction a été annulée : aucun compte n'a été créé.
                $erreurs['general'] = $e->getMessage();
            }
        }
        http_response_code(422);
        $this->afficherFormulaire($inscription->getValeurs(), $erreurs, $inscription->getEtiquettes());
    }

    private function redirigerSiConnecte(): void
    {
        if (Auth::estConnecte()) {
            $this->redirect(Auth::routeAccueil());
        }
    }

    /** Affiche le formulaire et note l'heure d'affichage (RG23). */
    private function afficherFormulaire(array $valeurs, array $erreurs, array $etiquettes): void
    {
        $_SESSION[self::CLE_AFFICHAGE] = time();
        $this->render('inscription/formulaire', [
            'titre' => 'Inscription en ligne',
            'description' => 'Inscrivez-vous en ligne à la clinique ' . APP_NAME . ' : un nutritionniste vous sera attribué.',
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'etiquettes' => $etiquettes,
            'nutritionnistes' => Nutritionniste::trouverActifs(),
        ], 'public');
    }
}
