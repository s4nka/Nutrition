<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AvisRepas;
use App\Models\CategorieRecette;
use App\Models\ConflitExclusion;
use App\Models\Nutriment;
use App\Models\Nutritionniste;
use App\Models\PatientExclusion;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\RepasProgramme;

/**
 * « Rechercher un repas » : recettes filtrées sur leurs apports PAR PORTION
 * (cahier des charges §3.4), avec tri, pagination et deux actions par résultat :
 * « Voir » (fiche de la recette) et « Ajouter au programme… ».
 *
 * Le calcul et le filtrage sont faits par Recette::rechercherParCriteres() (une
 * requête SQL agrégée). L'ajout au programme réutilise le point d'accès JSON de
 * l'éditeur (programmes/ajouter-repas-json), qui contrôle RG08, RG14, RG15 et RG16.
 */
final class RechercheController extends Controller
{
    public function repas(): void
    {
        $lecture = Recette::normaliserCriteres($_GET);
        $criteres = $lecture['criteres'];
        $tri = (string) ($_GET['tri'] ?? 'nom');
        if (!isset(Recette::TRIS[$tri])) {
            $tri = 'nom';
        }

        /** @var Nutritionniste $utilisateur */
        $utilisateur = $this->getUtilisateur();
        $programmes = $utilisateur->getProgrammesModifiables();

        // Programme présélectionné dans la fenêtre « Ajouter au programme… » (lien « Recherche
        // avancée » de l'éditeur). Il doit faire partie des programmes autorisés.
        $programmePreselectionne = filter_var($_GET['programme'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $patientPreselectionne = null;
        foreach ($programmes as $p) {
            if ($p->getId() === $programmePreselectionne) {
                $patientPreselectionne = $p->getPatient();
            }
        }
        if ($patientPreselectionne === null) {
            $programmePreselectionne = null;
        }

        // Phase 8D : « Exclure les recettes contenant les exclusions de ce patient », cochée par
        // défaut quand un programme est choisi. Le patient vient d'un programme AUTORISÉ (RG15, RG28).
        $exclure = false;
        if ($patientPreselectionne !== null && $patientPreselectionne->getExclusions() !== []) {
            $exclure = isset($_GET['exclure_envoye']) ? ($_GET['exclure'] ?? '') === '1' : true;
            if ($exclure) {
                $criteres['exclure_patient_id'] = $patientPreselectionne->getId();
            }
        }

        $total = Recette::compterParCriteres($criteres);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);

        // Paramètres à garder dans les liens de pagination : les champs tels que saisis.
        $parametres = ['tri' => $tri];
        foreach (array_merge(['q', 'categorie', 'origine'], array_keys(Recette::CRITERES)) as $champ) {
            $valeur = trim((string) ($_GET[$champ] ?? ''));
            if ($valeur !== '') {
                $parametres[$champ] = $valeur;
            }
        }

        if ($programmePreselectionne !== null) {
            $parametres['programme'] = $programmePreselectionne;
            if ($patientPreselectionne->getExclusions() !== []) {
                $parametres['exclure_envoye'] = '1';
                $parametres['exclure'] = $exclure ? '1' : '0';
            }
        }

        $resultats = Recette::rechercherParCriteres($criteres, $tri, $page);
        // Phase 8D (RG27) : pour CHAQUE patient des programmes proposés, les recettes de la page qui
        // contiennent une de ses exclusions — une seule requête pour tous les patients et toutes les recettes.
        $conflits = PatientExclusion::conflitsPourRecettes(
            array_unique(array_map(fn (Programme $p) => $p->getPatientId(), $programmes)),
            array_column($resultats, 'id')
        );
        $conflitsParPatient = [];
        foreach ($conflits as $patientId => $parRecette) {
            foreach ($parRecette as $recetteId => $liste) {
                $conflitsParPatient[$patientId][$recetteId] = [
                    'niveau' => ConflitExclusion::niveauLePlusGrave($liste),
                    'textes' => array_values(array_unique(array_map(fn (ConflitExclusion $c) => $c->getTexte(), $liste))),
                ];
            }
        }

        $this->render('recherche/repas', [
            'titre' => 'Rechercher un repas',
            'resultats' => $resultats,
            'exclure' => $exclure,
            'patientPreselectionne' => $patientPreselectionne,
            'conflitsParPatient' => $conflitsParPatient,
            'total' => $total,
            'criteres' => $criteres,
            'saisie' => $_GET,
            'erreurs' => $lecture['erreurs'],
            'tri' => $tri,
            'categories' => CategorieRecette::trouverToutes(),
            'unites' => $this->unites(),
            'programmes' => $programmes,
            // Phase 8C : recettes déjà refusées par le patient de chaque programme (badge d'avertissement).
            'refusParPatient' => AvisRepas::recettesRefuseesPar(array_unique(array_map(fn (Programme $p) => $p->getPatientId(), $programmes))),
            'programmePreselectionne' => $programmePreselectionne,
            'choixPortions' => RepasProgramme::choixPortions(),
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'recherche/repas',
                'parametres' => $parametres,
            ],
        ]);
    }

    /** @return array<string, string> code du nutriment => unité (kcal, g…) */
    private function unites(): array
    {
        $unites = [];
        foreach (Nutriment::trouverTous() as $n) {
            $unites[$n->getCode()] = $n->getUnite();
        }
        return $unites;
    }
}
