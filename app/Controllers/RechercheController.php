<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AvisRepas;
use App\Models\CategorieRecette;
use App\Models\Nutriment;
use App\Models\Nutritionniste;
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

        /** @var Nutritionniste $utilisateur */
        $utilisateur = $this->getUtilisateur();
        $programmes = $utilisateur->getProgrammesModifiables();

        // Programme présélectionné dans la fenêtre « Ajouter au programme… » (lien « Recherche
        // avancée » de l'éditeur). Il doit faire partie des programmes autorisés.
        $programmePreselectionne = filter_var($_GET['programme'] ?? null, FILTER_VALIDATE_INT) ?: null;
        if ($programmePreselectionne !== null) {
            $ids = array_map(fn (Programme $p) => $p->getId(), $programmes);
            if (!in_array($programmePreselectionne, $ids, true)) {
                $programmePreselectionne = null;
            } else {
                $parametres['programme'] = $programmePreselectionne;
            }
        }

        $this->render('recherche/repas', [
            'titre' => 'Rechercher un repas',
            'resultats' => Recette::rechercherParCriteres($criteres, $tri, $page),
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
