<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Nutritionniste chef : un nutritionniste avec des droits d'administration.
 *
 * Il hérite de tout ce que fait un Nutritionniste et redéfinit les
 * méthodes de droits (il voit tous les patients et peut modifier tout
 * aliment ou recette). Il gère aussi les comptes des nutritionnistes.
 */
class NutritionnisteChef extends Nutritionniste
{
    /** Le compte chef de la clinique (le plus ancien s'il y en a plusieurs), ou null. */
    public static function trouverPremier(): ?NutritionnisteChef
    {
        $id = self::lireValeur('SELECT id FROM utilisateur WHERE role = ? ORDER BY id LIMIT 1', [self::ROLE_CHEF]);
        $chef = $id === null ? null : self::trouverParId((int) $id);
        return $chef instanceof NutritionnisteChef ? $chef : null;
    }

    public function getRole(): string
    {
        return self::ROLE_CHEF;
    }

    public function getLibelleRole(): string
    {
        return 'Nutritionniste chef';
    }

    /** Le chef a accès à tous les patients de la clinique. */
    public function peutGererPatient(Patient $patient): bool
    {
        return true;
    }

    /** Le chef peut modifier ou supprimer tout aliment et toute recette. */
    public function peutModifierContenuDe(?int $auteurId): bool
    {
        return true;
    }

    /**
     * Crée le compte d'un nouveau nutritionniste.
     *
     * @param array{nom: string, prenom: string, email: string, telephone?: ?string, specialite?: ?string} $donnees
     */
    public function ajouterNutritionniste(array $donnees, string $motDePasseProvisoire): Nutritionniste
    {
        $nutritionniste = new Nutritionniste();
        $this->appliquerDonnees($nutritionniste, $donnees);
        $nutritionniste->enregistrer($motDePasseProvisoire);
        return $nutritionniste;
    }

    /** Modifie les informations d'un nutritionniste. */
    public function modifierNutritionniste(Nutritionniste $nutritionniste, array $donnees): void
    {
        $this->appliquerDonnees($nutritionniste, $donnees);
        $nutritionniste->enregistrer();
    }

    /**
     * Désactive un compte (RG06 : jamais de suppression).
     * @throws \LogicException si le chef essaie de désactiver son propre compte
     */
    public function desactiverCompte(Utilisateur $utilisateur): void
    {
        if ($utilisateur->getId() === $this->id) {
            throw new \LogicException('Vous ne pouvez pas désactiver votre propre compte.');
        }
        $utilisateur->modifierActif(false);
    }

    /** Réactive un compte désactivé. */
    public function activerCompte(Utilisateur $utilisateur): void
    {
        $utilisateur->modifierActif(true);
    }

    /** Copie les champs du formulaire dans l'objet nutritionniste. */
    private function appliquerDonnees(Nutritionniste $nutritionniste, array $donnees): void
    {
        $nutritionniste->setNom($donnees['nom']);
        $nutritionniste->setPrenom($donnees['prenom']);
        $nutritionniste->setEmail($donnees['email']);
        $nutritionniste->setTelephone($donnees['telephone'] ?? null);
        $nutritionniste->setSpecialite($donnees['specialite'] ?? null);
    }
}
