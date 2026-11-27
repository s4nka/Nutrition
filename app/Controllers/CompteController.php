<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Patient;
use App\Models\PatientExclusion;

/**
 * « Mon compte » : informations de l'utilisateur connecté et changement
 * de mot de passe. Accessible à tous les rôles.
 * Phase 8D : le patient y déclare aussi ses allergies et exclusions.
 */
final class CompteController extends Controller
{
    /** Affiche les informations du compte et le formulaire de mot de passe. */
    public function index(): void
    {
        $this->afficherPage([]);
    }

    /** Traite le changement de mot de passe (POST). */
    public function motDePasse(): void
    {
        $this->requirePost();
        $utilisateur = $this->getUtilisateur();

        $validation = (new Validator($_POST))
            ->obligatoire('ancien', 'Le mot de passe actuel')
            ->obligatoire('nouveau', 'Le nouveau mot de passe')
            ->motDePasse('nouveau')
            ->obligatoire('confirmation', 'La confirmation')
            ->identique('nouveau', 'confirmation', 'Les deux mots de passe ne sont pas identiques.');

        $ancien = (string) ($_POST['ancien'] ?? '');
        $nouveau = (string) ($_POST['nouveau'] ?? '');

        if ($ancien !== '' && !$utilisateur->verifierMotDePasse($ancien)) {
            $validation->ajouterErreur('ancien', 'Le mot de passe actuel est incorrect.');
        }
        if ($ancien !== '' && $ancien === $nouveau) {
            $validation->ajouterErreur('nouveau', "Le nouveau mot de passe doit être différent de l'actuel.");
        }

        if (!$validation->estValide()) {
            // Les mots de passe ne sont jamais réaffichés dans le formulaire.
            $this->afficherPage($validation->getErreurs());
            return;
        }

        $utilisateur->changerMotDePasse($ancien, $nouveau);
        Flash::succes('Votre mot de passe a été modifié.');
        $this->redirect('compte/index');
    }

    /**
     * Le patient enregistre SES allergies et exclusions (POST, patient seulement : routeur).
     * RG28 : il ne touche qu'à son propre dossier (identifiant pris dans la session, jamais
     * dans le formulaire) ; les exclusions déclarées par son nutritionniste sont conservées
     * telles quelles (PatientExclusion::synchroniser(), $seulementLesSiennes = vrai).
     */
    public function exclusions(): void
    {
        $this->requirePost();
        $patient = $this->getUtilisateur();
        if (!$patient instanceof Patient) {
            $this->afficherErreur(403);
        }
        [$exclusions, $erreurs] = PatientExclusion::depuisSaisie($_POST['exclusions'] ?? []);
        if ($erreurs !== []) {
            http_response_code(422);
            $this->afficherPage(['exclusions' => implode(' ', $erreurs)], $exclusions);
            return;
        }
        $bilan = PatientExclusion::synchroniser($patient->getId(), $exclusions, $patient, true);
        Flash::succes($bilan['ajoutees'] + $bilan['modifiees'] + $bilan['retirees'] === 0
            ? 'Aucun changement dans vos allergies.'
            : 'Vos allergies et intolérances ont été enregistrées. Votre nutritionniste les voit dans votre dossier.');
        $this->redirect('compte/index');
    }

    /**
     * Phase 8F : le patient a terminé ou passé la visite guidée de son espace (POST, jeton CSRF).
     * Elle n'est plus jamais montrée ensuite (date enregistrée dans utilisateur.tour_vu_le).
     */
    public function tourVuJson(): void
    {
        $this->requirePost();
        $patient = $this->getUtilisateur();
        if (!$patient instanceof Patient) {
            $this->json(['erreur' => 'Accès refusé.'], 403);
        }
        $patient->marquerTourVu();
        $this->json(['ok' => true]);
    }

    /**
     * @param PatientExclusion[]|null $saisies étiquettes envoyées (réaffichées après une erreur),
     *                                         null = celles enregistrées
     */
    private function afficherPage(array $erreurs, ?array $saisies = null): void
    {
        $utilisateur = $this->getUtilisateur();
        $etiquettes = [];
        if ($utilisateur instanceof Patient) {
            $patientId = $utilisateur->getId();
            $enregistrees = $utilisateur->getExclusions();
            // Celles du nutritionniste restent affichées (verrouillées) même après une erreur.
            $verrouillees = array_filter($enregistrees, fn (PatientExclusion $e) => $e->getDeclareePar() !== $patientId);
            $liste = $saisies === null ? $enregistrees : array_merge(array_values($verrouillees), $saisies);
            $etiquettes = array_map(fn (PatientExclusion $e) => $e->versEtiquette($patientId), $liste);
        }
        $this->render('compte/index', [
            'titre' => 'Mon compte',
            'erreurs' => $erreurs,
            'etiquettes' => $etiquettes,
            'scripts' => $utilisateur instanceof Patient ? ['js/saisie-etiquettes.js'] : [],
        ]);
    }
}
