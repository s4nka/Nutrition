<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Models\Allergene;

/**
 * Paramètres : familles d'allergènes et leurs aliments (phase 8D, réservé au chef :
 * le routeur le vérifie pour chaque route).
 *
 * Le chef peut : lister les familles, en ajouter, les renommer, modifier leurs synonymes,
 * ajouter un aliment (auto-complétion des aliments), en retirer un, et « Proposer des
 * aliments par mot-clé » : un APERÇU des aliments trouvés, qu'il coche avant de les ajouter.
 * Toutes les modifications passent par POST avec jeton CSRF.
 */
final class AllergeneController extends Controller
{
    public function liste(): void
    {
        $this->render('allergenes/liste', [
            'titre' => 'Familles d\'allergènes',
            'familles' => Allergene::lister(),
        ]);
    }

    public function creer(): void
    {
        $this->afficherFormulaire(null, ['nom' => '', 'synonymes' => '', 'type' => Allergene::TYPE_COURANT], []);
    }

    /** Crée une famille (POST). */
    public function enregistrer(): void
    {
        $this->requirePost();
        $famille = new Allergene();
        $this->remplir($famille);
        $erreurs = $famille->valider();
        if ($erreurs !== []) {
            $this->afficherFormulaire(null, $this->valeursSaisies(), $erreurs);
            return;
        }
        $famille->enregistrer();
        Flash::succes('La famille « ' . $famille->getNom() . ' » a été ajoutée. Ajoutez maintenant ses aliments.');
        $this->redirect('allergenes/voir', ['id' => $famille->getId()]);
    }

    /** Fiche d'une famille : informations et liste paginée de ses aliments. */
    public function voir(): void
    {
        $famille = $this->trouverFamille();
        $recherche = trim((string) ($_GET['q'] ?? ''));
        $total = $famille->compterAliments($recherche);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);
        $this->render('allergenes/voir', [
            'titre' => $famille->getNom(),
            'famille' => $famille,
            'aliments' => $famille->getAliments($recherche, $page),
            'recherche' => $recherche,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'allergenes/voir',
                'parametres' => array_filter(['id' => $famille->getId(), 'q' => $recherche]),
            ],
        ]);
    }

    public function modifier(): void
    {
        $famille = $this->trouverFamille();
        $this->afficherFormulaire($famille, [
            'nom' => $famille->getNom(),
            'synonymes' => (string) $famille->getSynonymes(),
            'type' => $famille->getType(),
        ], []);
    }

    /** Renomme la famille, modifie ses synonymes et son type (POST). */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $famille = $this->trouverFamille();
        $this->remplir($famille);
        $erreurs = $famille->valider();
        if ($erreurs !== []) {
            $this->afficherFormulaire($famille, $this->valeursSaisies(), $erreurs);
            return;
        }
        $famille->enregistrer();
        Flash::succes('La famille « ' . $famille->getNom() . ' » a été enregistrée.');
        $this->redirect('allergenes/voir', ['id' => $famille->getId()]);
    }

    /** Supprime une famille qu'aucun patient n'a déclarée (POST). */
    public function supprimer(): void
    {
        $this->requirePost();
        $famille = $this->trouverFamille();
        try {
            $famille->supprimer();
            Flash::succes('La famille « ' . $famille->getNom() . ' » a été supprimée.');
            $this->redirect('allergenes/liste');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('allergenes/voir', ['id' => $famille->getId()]);
        }
    }

    /** Ajoute UN aliment, choisi avec l'auto-complétion des aliments (POST). */
    public function ajouterAliment(): void
    {
        $this->requirePost();
        $famille = $this->trouverFamille();
        $alimentId = filter_var($_POST['aliment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($alimentId === false) {
            Flash::erreur('Choisissez un aliment dans la liste des suggestions.');
            $this->redirect('allergenes/voir', ['id' => $famille->getId()]);
        }
        try {
            $ajoute = $famille->ajouterAliment($alimentId);
            Flash::succes($ajoute ? 'L\'aliment a été ajouté à la famille « ' . $famille->getNom() . ' ».'
                : 'Cet aliment faisait déjà partie de la famille.');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('allergenes/voir', ['id' => $famille->getId()]);
    }

    /** Retire un aliment de la famille (POST). */
    public function retirerAliment(): void
    {
        $this->requirePost();
        $famille = $this->trouverFamille();
        $alimentId = filter_var($_POST['aliment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($alimentId !== false) {
            $famille->retirerAliment($alimentId);
            Flash::succes('L\'aliment a été retiré de la famille « ' . $famille->getNom() . ' ».');
        }
        $this->redirect('allergenes/voir', ['id' => $famille->getId(), 'q' => (string) ($_POST['q'] ?? '')]);
    }

    /**
     * Aperçu « Proposer des aliments par mot-clé » (GET, JSON) : aliments dont le nom contient
     * un des mots-clés et qui ne sont pas encore dans la famille. Rien n'est enregistré.
     */
    public function apercuMotCleJson(): void
    {
        $famille = $this->trouverFamille(true);
        $motsCles = is_string($_GET['mots'] ?? null) ? mb_substr($_GET['mots'], 0, 200) : '';
        $aliments = $famille->proposerAlimentsParMotCle($motsCles);
        $this->json([
            'aliments' => $aliments,
            'limite_atteinte' => count($aliments) >= Allergene::LIMITE_PROPOSITIONS,
        ]);
    }

    /** Ajoute les aliments cochés dans l'aperçu (POST). */
    public function ajouterAliments(): void
    {
        $this->requirePost();
        $famille = $this->trouverFamille();
        $ids = $_POST['aliments'] ?? [];
        $ids = is_array($ids) ? array_slice($ids, 0, Allergene::LIMITE_PROPOSITIONS) : [];
        $ajoutes = $famille->ajouterAliments(array_map('intval', $ids));
        if ($ajoutes === 0) {
            Flash::info('Aucun aliment ajouté : cochez au moins un aliment de l\'aperçu.');
        } else {
            Flash::succes($ajoutes . ' aliment' . ($ajoutes > 1 ? 's ajoutés' : ' ajouté') . ' à la famille « ' . $famille->getNom() . ' ».');
        }
        $this->redirect('allergenes/voir', ['id' => $famille->getId()]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    private function trouverFamille(bool $json = false): Allergene
    {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $famille = $id === false || $id === null ? null : Allergene::trouverParId($id);
        if ($famille === null) {
            if ($json) {
                $this->json(['erreur' => 'Cette famille n\'existe pas.'], 404);
            }
            $this->afficherErreur(404);
        }
        return $famille;
    }

    private function remplir(Allergene $famille): void
    {
        $famille->setNom((string) ($_POST['nom'] ?? ''));
        $famille->setSynonymes((string) ($_POST['synonymes'] ?? ''));
        $famille->setType((string) ($_POST['type'] ?? ''));
    }

    /** @return array<string, string> */
    private function valeursSaisies(): array
    {
        return [
            'nom' => trim((string) ($_POST['nom'] ?? '')),
            'synonymes' => trim((string) ($_POST['synonymes'] ?? '')),
            'type' => (string) ($_POST['type'] ?? ''),
        ];
    }

    private function afficherFormulaire(?Allergene $famille, array $valeurs, array $erreurs): void
    {
        if ($erreurs !== []) {
            http_response_code(422);
        }
        $this->render('allergenes/formulaire', [
            'titre' => $famille === null ? 'Nouvelle famille d\'allergènes' : 'Modifier « ' . $famille->getNom() . ' »',
            'famille' => $famille,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
        ]);
    }
}
