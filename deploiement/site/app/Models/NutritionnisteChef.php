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
     * Le chef voit tous les patients de la clinique ; il peut filtrer par nutritionniste.
     * @return Patient[]
     */
    public function getPatients(string $recherche, ?bool $actif, int $page, ?int $filtreNutritionniste = null): array
    {
        return Patient::rechercher($recherche, $actif, $filtreNutritionniste, $page);
    }

    public function compterPatients(string $recherche, ?bool $actif, ?int $filtreNutritionniste = null): int
    {
        return Patient::compterRecherche($recherche, $actif, $filtreNutritionniste);
    }

    /**
     * Le chef voit les programmes de toute la clinique.
     * @return Programme[]
     */
    public function getProgrammes(string $recherche, ?string $statut, ?int $patientId, int $page): array
    {
        return Programme::rechercher(null, $recherche, $statut, $patientId, $page);
    }

    public function compterProgrammes(string $recherche, ?string $statut, ?int $patientId): int
    {
        return Programme::compterRecherche(null, $recherche, $statut, $patientId);
    }

    /** Le chef peut ajouter un repas aux programmes de toute la clinique. */
    public function getProgrammesModifiables(): array
    {
        return Programme::modifiablesPourReferent(null);
    }

    /** Tableau de bord du chef : les mêmes indicateurs, pour toute la clinique. */
    public function getTableauDeBord(): TableauDeBord
    {
        return new TableauDeBord(null);
    }

    /** Le chef peut créer un patient pour lui-même ou le rattacher directement à un autre nutritionniste. */
    public function creerPatient(array $donnees, string $motDePasseProvisoire, ?Nutritionniste $referent = null, ?array $exclusions = null): Patient
    {
        $patient = new Patient();
        $patient->modifierInformations($donnees);
        if ($exclusions !== null) {
            // Phase 8D : allergies et exclusions enregistrées dans la même transaction que le dossier.
            $patient->definirExclusions($exclusions, $this);
        }
        $patient->setNutritionnisteId(($referent ?? $this)->getId());
        $patient->creer($motDePasseProvisoire, $this->id);
        return $patient;
    }

    /**
     * Réaffectation DIRECTE d'un patient par le chef (RG07 ; RG15 : l'ancien perd l'accès).
     * La ligne d'historique (affectation) est écrite dans la même transaction.
     *
     * @param string|null $note note interne facultative (visible par le chef seulement, RG18)
     * Pour une personne inscrite en ligne dont l'inscription est encore EN ATTENTE, il faut
     * passer par la demande d'inscription (accepterDemande()) : sinon la demande resterait
     * ouverte alors que le patient est déjà suivi. Après un refus, l'affectation directe
     * reste possible (le chef revient sur sa décision).
     *
     * @throws \DomainException si le nouveau nutritionniste est désactivé ou est déjà le référent,
     *                          ou si l'inscription du patient attend encore une décision
     */
    public function reaffecterPatient(Patient $patient, Nutritionniste $nouveau, ?string $note = null): Affectation
    {
        if ($patient->estEnAttenteAffectation() && $patient->estInscriptionEnAttente()) {
            throw new \DomainException('Cette personne attend la validation de son inscription : '
                . 'traitez sa demande d\'inscription pour lui attribuer un nutritionniste.');
        }
        $this->verifierReaffectation($patient, $nouveau);
        return $patient->reaffecter($nouveau, $this, null, $note);
    }

    /**
     * Accepte la demande d'un patient (RG20).
     *
     * Pour une demande de changement de nutritionniste, le patient est réaffecté au
     * nutritionniste choisi par le chef, et la demande est marquée « acceptée », dans
     * UNE transaction : si une écriture échoue (par exemple la demande a été traitée
     * entre-temps dans un autre onglet), rien n'est enregistré, le patient garde son
     * nutritionniste et aucune ligne d'historique n'est écrite.
     * Pour une INSCRIPTION en ligne (phase 8B, RG22), c'est le même mécanisme : le chef
     * choisit le nutritionniste, et la première ligne d'historique (ancien = aucun) est
     * écrite avec la décision, dans la même transaction.
     * Pour un signalement ou une autre demande, seule la demande est mise à jour
     * (« Prise en compte » / « Acceptée »), avec une réponse facultative.
     *
     * @param Nutritionniste|null $nouveau obligatoire pour un changement ou une inscription, ignoré sinon
     * @throws \DomainException demande déjà traitée, nutritionniste manquant, désactivé ou identique
     */
    public function accepterDemande(Demande $demande, ?Nutritionniste $nouveau, ?string $reponse = null): void
    {
        if (!$demande->estEnAttente()) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
        $patient = Utilisateur::trouverParId($demande->getPatientId());
        if (!$patient instanceof Patient) {
            throw new \DomainException('Patient introuvable.');
        }
        if ($demande->attribueUnNutritionniste()) {
            if ($nouveau === null) {
                throw new \DomainException($demande->estInscription()
                    ? 'Choisissez le nutritionniste qui suivra ce patient.'
                    : 'Choisissez le nouveau nutritionniste du patient.');
            }
            $this->verifierReaffectation($patient, $nouveau);
        }
        self::enTransaction(function () use ($demande, $patient, $nouveau, $reponse): void {
            if ($demande->attribueUnNutritionniste()) {
                // 1. patient.nutritionniste_id + 2. ligne d'historique liée à la demande…
                $patient->reaffecter($nouveau, $this, $demande->getId());
            }
            // 3. … et la décision sur la demande. Une erreur ici annule aussi 1 et 2.
            $demande->enregistrerTraitement(Demande::STATUT_ACCEPTEE, $reponse, $this);
        });
    }

    /**
     * Refuse la demande d'un patient (RG20 : une réponse au patient est obligatoire).
     * @throws \DomainException réponse vide ou demande déjà traitée
     */
    public function refuserDemande(Demande $demande, string $reponse): void
    {
        if (trim($reponse) === '') {
            throw new \DomainException('Pour refuser une demande, écrivez une réponse au patient qui explique la décision.');
        }
        if (!$demande->estEnAttente()) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
        $demande->enregistrerTraitement(Demande::STATUT_REFUSEE, $reponse, $this);
    }

    /**
     * Contrôles communs aux deux chemins de réaffectation (RG07, RG15).
     * @throws \DomainException
     */
    private function verifierReaffectation(Patient $patient, Nutritionniste $nouveau): void
    {
        if (!$nouveau->estActif()) {
            throw new \DomainException('Impossible de réaffecter le patient à un compte désactivé.');
        }
        if ($nouveau->getId() === $patient->getNutritionnisteId()) {
            throw new \DomainException($nouveau->getNomComplet() . ' suit déjà ce patient.');
        }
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
